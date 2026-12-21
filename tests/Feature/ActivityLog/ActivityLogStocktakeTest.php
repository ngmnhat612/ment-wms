<?php

namespace Tests\Feature\ActivityLog;

use App\Enums\InventoryCheckType;
use App\Services\Stocktake\InventoryCheckService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\Feature\Stocktake\Concerns\BuildsStocktakeFixtures;
use Tests\TestCase;

class ActivityLogStocktakeTest extends TestCase
{
    use BuildsStocktakeFixtures, RefreshDatabase;

    public function test_stocktake_start_count_and_cancel_are_logged(): void
    {
        $this->buildFixtures();
        $check   = $this->makeStartedCheck(InventoryCheckType::Quantity);
        $service = app(InventoryCheckService::class);

        $service->updateDetails($check, [['id' => $check->details()->value('id'), 'actual_qty' => 8]]);
        $service->cancel($check->fresh());

        $events = Activity::query()->where('log_name', 'stocktake')->orderBy('id')->pluck('event')->all();

        $this->assertSame(['created', 'started', 'frozen', 'counted', 'cancelled', 'unfrozen'], $this->sortFreeze($events));
    }

    /** Thứ tự hủy phiếu / mở khóa kho không quan trọng. */
    private function sortFreeze(array $events): array
    {
        $tail = array_splice($events, -2);
        sort($tail);

        return array_merge($events, $tail);
    }
}
