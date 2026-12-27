@section('title', 'Xác nhận mật khẩu')
<x-guest-layout>
    <div class="card p-3">
        <div class="card-body">
            <h5 class="fw-semibold mb-2">Xác nhận mật khẩu</h5>
            <p class="text-body-secondary small mb-4">
                Đây là khu vực bảo mật. Vui lòng xác nhận mật khẩu trước khi tiếp tục.
            </p>

            <form method="POST" action="{{ route('password.confirm') }}">
                @csrf

                <div class="mb-3">
                    <x-ui.form-field name="password" label="Mật khẩu" type="password" required autocomplete="current-password" />
                </div>

                <div class="d-flex justify-content-end">
                    <button type="submit" class="btn btn-primary">Xác nhận</button>
                </div>
            </form>
        </div>
    </div>
</x-guest-layout>
