<?php

namespace Tests\Feature\Permission;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Route;
use ReflectionClass;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Chặn việc thêm route mới mà quên kiểm quyền: mọi route sau đăng nhập phải có
 * authorize/Gate/can trong method, hoặc FormRequest::authorize() thật sự kiểm tra.
 */
class RouteAuthorizationCoverageTest extends TestCase
{
    /** Chỉ thao tác trên tài khoản của chính mình hoặc trang dành cho mọi người đã đăng nhập. */
    private const SELF_SERVICE = [
        'confirm-password', 'password', 'logout', 'under-construction',
        // Thông báo: controller chỉ truy vấn notifications() của người đăng nhập (người khác nhận 404).
        'notifications', 'notifications/{id}/read', 'notifications/read-all',
    ];

    public function test_every_authenticated_route_checks_permission(): void
    {
        $unprotected = [];

        foreach (Route::getRoutes() as $route) {
            if (! in_array('auth', $route->gatherMiddleware(), true) || in_array($route->uri(), self::SELF_SERVICE, true)) {
                continue;
            }

            $action = $route->getActionName();

            if (str_starts_with($action, 'Closure') || str_contains($route->uri(), 'profile')) {
                continue;
            }

            [$class, $method] = explode('@', $action);
            $this->assertTrue(method_exists($class, $method), "Route {$route->uri()} trỏ tới method không tồn tại: {$action}");

            if (! $this->controllerChecks($class, $method) && ! $this->requestChecks($class, $method)) {
                $unprotected[] = "{$route->methods()[0]} {$route->uri()} ({$action})";
            }
        }

        $this->assertSame([], $unprotected, "Route chưa kiểm quyền:\n" . implode("\n", $unprotected));
    }

    private function controllerChecks(string $class, string $method): bool
    {
        $m = new ReflectionMethod($class, $method);
        $lines = array_slice(file($m->getFileName()), $m->getStartLine() - 1, $m->getEndLine() - $m->getStartLine() + 1);

        return (bool) preg_match('/authorize\(|Gate::|->can\(|->cannot\(/', implode('', $lines));
    }

    private function requestChecks(string $class, string $method): bool
    {
        foreach ((new ReflectionMethod($class, $method))->getParameters() as $param) {
            $type = $param->getType()?->getName();

            if ($type && is_subclass_of($type, FormRequest::class)) {
                $file = (new ReflectionClass($type))->getFileName();

                if (! preg_match('/function authorize\(\)[^{]*\{\s*return true;/', file_get_contents($file))) {
                    return true;
                }
            }
        }

        return false;
    }
}
