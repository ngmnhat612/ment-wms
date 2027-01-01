    @extends('layouts.app')

@section('title', 'Nhân viên')

@section('breadcrumb')
  <li class="breadcrumb-item">Admin</li>
  <li class="breadcrumb-item">Quản lý</li>
  <li class="breadcrumb-item active">Nhân viên</li>
@endsection

@section('content')

  <x-ui.page-header>
    <x-slot:actions>
      @can('employee.create')
        <x-ui.button variant="add" onclick="openEmployeeModal()" />
      @endcan
    </x-slot:actions>
  </x-ui.page-header>

  <div class="card">
    <x-ui.inline-filter :action="route('master.employee.index')" :fields="['search', 'department_id', 'status']">
      <x-ui.search-input name="search" class="wms-filter-search" placeholder="Tìm kiếm theo mã, tên nhân viên hoặc số điện thoại" />

      <select class="form-select wms-filter-select-lg" name="department_id" aria-label="Bộ phận" onchange="this.form.submit()">
        <option value="">Bộ phận</option>
        @foreach ($departments as $dept)
          <option value="{{ $dept->id }}" @selected((string) request('department_id') === (string) $dept->id)>
            {{ $dept->name }}
          </option>
        @endforeach
      </select>

      <select class="form-select wms-filter-select" name="status" aria-label="Trạng thái" onchange="this.form.submit()">
        <option value="">Trạng thái</option>
        @foreach (\App\Enums\ActiveStatus::options() as $val => $label)
          <option value="{{ $val }}" @selected(request('status') === (string) $val)>
            {{ $label }}
          </option>
        @endforeach
      </select>
    </x-ui.inline-filter>

    <x-ui.data-table :paginator="$employees" label="nhân viên" :nowrap-head="false">
      <x-slot:head>
        <tr>
          <th class="text-center col-idx">#</th>
          <x-ui.sort-th col="code" label="Mã NV" class="col-md" />
          <x-ui.sort-th col="name" label="Họ tên" />
          <th class="col-md">Số điện thoại</th>
          <th class="col-md">Bộ phận</th>
          <x-ui.sort-th col="role" label="Vai trò" class="col-sm" />
          <x-ui.sort-th col="username" label="Tài khoản" class="col-lg" />
          <x-ui.sort-th col="note" label="Ghi chú" class="col-md" />
          <th class="text-center col-status">Trạng thái</th>
          <th class="text-center col-actions-lg">Thao tác</th>
        </tr>
      </x-slot:head>

      @forelse ($employees as $index => $emp)
        @php
          $empPayload = [
              'id' => $emp->id,
              'code' => $emp->code,
              'name' => $emp->name,
              'phone_number' => $emp->phone_number ?? '',
              'department_id' => $emp->department_id,
              'note' => $emp->note ?? '',
              'status' => $emp->status->value,
              'lock_version' => (int) ($emp->lock_version ?? 1),
          ];
          $accPayload = [
              'id' => $emp->id,
              'name' => $emp->name,
              'code' => $emp->code ?? '',
              'account' => $emp->account ? [
                  'username' => $emp->account->username,
                  'role' => $emp->account->getRoleNames()->first(),
                  'status' => $emp->account->status->value ?? 1,
                  'lock_version' => (int) ($emp->account->lock_version ?? 1),
              ] : null,
          ];
        @endphp
        <tr>
          <th scope="row" class="text-center">
            {{ ($employees->currentPage() - 1) * $employees->perPage() + $index + 1 }}
          </th>
          <td><x-ui.code :value="$emp->code" /></td>
          <td class="fw-medium">{{ $emp->name ?? '-' }}</td>
          <td class="small">
            @if ($emp->phone_number)
              <span class="text-body text-decoration-none">
                <x-ui.icon name="cil-phone" size="sm" class="me-1" />
                {{ $emp->phone_number }}
              </span>
            @else
              -
            @endif
          </td>
          <td class="small">{{ $emp->department->name ?? '-' }}</td>

          <td class="small">
            @if ($emp->account)
              @php $roleName = $emp->account->getRoleNames()->first(); @endphp
              {{ $roleName ?? '-' }}
            @else
              -
            @endif
          </td>

          <td class="small">
            @if ($emp->account)
              <span class="text-body text-decoration-none">
                <x-ui.icon name="cil-user" size="sm" class="me-1" />
                {{ $emp->account->username }}
              </span>
            @else
              -
            @endif
          </td>

          <td class="small" title="{{ $emp->note }}">
            {{ truncate_text($emp->note) }}
          </td>

          <td class="text-center">
            <x-ui.status-badge :status="$emp->status" />
          </td>

          <td class="text-center">
            @php
              $canEditEmp = auth()->user()->can('employee.edit');
              $canDeleteEmp = auth()->user()->can('employee.delete');
              $canManageAcc = $emp->account
                  ? auth()->user()->can('account.edit')
                  : auth()->user()->can('account.create');
            @endphp
            @if ($canEditEmp || $canManageAcc || $canDeleteEmp)
            <x-ui.row-actions>
              @if ($canEditEmp)
                <x-ui.row-action type="edit" title="Sửa hồ sơ" :data-edit-employee="json_encode($empPayload)" />
              @endif

              @if ($canManageAcc)
                <x-ui.row-action type="custom"
                    :icon="$emp->account ? 'cil-settings' : 'cil-user-plus'"
                    :title="$emp->account ? 'Chỉnh sửa tài khoản' : 'Thêm tài khoản'"
                    :data-edit-account="json_encode($accPayload)" />
              @endif

              @if ($canDeleteEmp)
                <x-ui.row-action type="delete"
                    :data-delete-emp-id="$emp->id"
                    :data-delete-emp-name="$emp->name"
                    :data-delete-emp-account="$emp->account ? '1' : '0'" />
              @endif
            </x-ui.row-actions>
            @else
              <span class="text-body-secondary">-</span>
            @endif
          </td>
        </tr>
      @empty
        <x-ui.empty-state
          :colspan="10"
          icon="cil-people"
          text="Chưa có nhân viên nào"
          :hint="request('search') ? 'Không tìm thấy kết quả cho \"' . request('search') . '\"' : null" />
      @endforelse
    </x-ui.data-table>
  </div>

  <x-ui.form-modal id="employeeModal" form-id="employeeForm" title="Thêm nhân viên" method-id="empMethod" record-id-field="empFormId">
    <input type="hidden" name="lock_version" id="empLockVersion" value="{{ old('lock_version') }}">
    <div class="row g-3">
      <div class="col-sm-4">
        <label class="form-label fw-medium">Mã</label>
        <input type="text"
               class="form-control input-code {{ $errors->has('code') ? 'is-invalid' : '' }}"
               name="code" id="empCode"
               value="{{ old('code') }}"
               placeholder="Tự động" maxlength="20"
            onblur="checkEmployeeCodeUnique(this, 'empCodeError')">
        <div class="invalid-feedback" id="empCodeError">@error('code'){{ $message }}@enderror</div>
      </div>
      <div class="col-sm-8">
        <label class="form-label fw-medium">Tên <span class="text-danger">*</span></label>
        <input type="text"
               class="form-control {{ $errors->has('name') ? 'is-invalid' : '' }}"
               name="name" id="empName"
               value="{{ old('name') }}"
               placeholder="Nhập họ và tên" maxlength="200" required
               oninput="this.classList.remove('is-invalid')">
        @error('name')
          <div class="invalid-feedback">{{ $message }}</div>
        @enderror
      </div>
      <div class="col-12">
        <label class="form-label fw-medium">Bộ phận</label>
        <select class="form-select {{ $errors->has('department_id') ? 'is-invalid' : '' }}"
                name="department_id" id="empDepartment"
                onchange="this.classList.remove('is-invalid')">
          <option value="">- Chọn bộ phận -</option>
          @foreach ($departments as $dept)
            <option value="{{ $dept->id }}" {{ (string) old('department_id') === (string) $dept->id ? 'selected' : '' }}>
              {{ $dept->name }}
            </option>
          @endforeach

          @foreach ($departmentsAllIds as $dept)
            @if ($dept->status?->value !== \App\Enums\ActiveStatus::Active->value)
              <option value="{{ $dept->id }}" class="d-none" data-inactive="1"
                      {{ (string) old('department_id') === (string) $dept->id ? 'selected' : '' }}>
                {{ $dept->name }} (Ngưng hoạt động)
              </option>
            @endif
          @endforeach
        </select>
        @error('department_id')
          <div class="invalid-feedback">{{ $message }}</div>
        @enderror
      </div>
      <div class="col-12">
        <label class="form-label fw-medium">Số điện thoại</label>
        <input type="text"
              class="form-control {{ $errors->has('phone_number') ? 'is-invalid' : '' }}"
              name="phone_number" id="empPhone"
              value="{{ old('phone_number') }}"
              placeholder="Nhập số điện thoại" maxlength="20" pattern="[0-9+\- ]+" title="Chỉ gồm chữ số, dấu cách, + và -."
              inputmode="tel"
              oninput="sanitizePhone(this)">
        @error('phone_number')
          <div class="invalid-feedback">{{ $message }}</div>
        @enderror
      </div>
      <div class="col-12">
        <label class="form-label fw-medium">Ghi chú</label>
        <textarea class="form-control" name="note" id="empNote"
                  rows="2" maxlength="500">{{ old('note') }}</textarea>
      </div>
      <x-ui.status-radio name="status" id-prefix="empStatus" class="col-12" />
    </div>

    <x-slot:footer>
      <button type="button" class="btn btn-outline-secondary" data-coreui-dismiss="modal">Hủy</button>
      <button type="submit" id="empSubmitBtn" class="btn btn-primary">
        <span id="empSubmitSpinner" class="spinner-border spinner-border-sm me-1 d-none" role="status" aria-hidden="true"></span>
        <span id="empSubmitLabel">Lưu</span>
      </button>
    </x-slot:footer>
  </x-ui.form-modal>

  <x-ui.form-modal id="accountModal" form-id="accountForm" title="Thêm tài khoản" method-id="accMethod">
    <input type="hidden" name="employee_id" id="accEmployeeId">
    <input type="hidden" name="lock_version" id="accLockVersion" value="{{ old('lock_version') }}">
    <x-ui.alert type="info" class="mb-3"><strong id="accEmpName"></strong></x-ui.alert>

    <div class="row g-3">
      <div class="col-12">
        <label class="form-label fw-medium">Tên đăng nhập <span class="text-danger" id="accUsernameRequired">*</span></label>
            <input type="text" class="form-control @error('username') is-invalid @enderror" name="username" id="accUsername"
                placeholder="Chỉ dùng chữ thường, số và @ _ ." maxlength="100" value="{{ old('username') }}"
                autocomplete="off"
                oninput="sanitizeUsernameInput(this); this.classList.remove('is-invalid')"
                onblur="checkAccountUsernameUnique(this, 'accUsernameError')">
            <div class="invalid-feedback" id="accUsernameError">@error('username'){{ $message }}@enderror</div>
      </div>

      <div class="col-12">
        <label class="form-label fw-medium" id="accPasswordLabel">Mật khẩu <span class="text-danger">*</span></label>
        <div class="input-group">
          <input type="password"
                class="form-control @error('password') is-invalid @enderror @error('new_password') is-invalid @enderror"
                name="password" id="accPassword" placeholder="Tối thiểu 8 ký tự" maxlength="72"
                autocomplete="new-password"
                oninput="this.classList.remove('is-invalid'); document.getElementById('accPasswordConfirm').classList.remove('is-invalid')">
          <button type="button" id="accPasswordToggleBtn" class="btn btn-secondary" tabindex="-1"
                  onclick="togglePasswordVisibility('accPassword', this)" aria-label="Hiện/ẩn mật khẩu">
            <x-ui.icon name="cil-low-vision" />
          </button>
        </div>
        @error('password')
          <div class="invalid-feedback d-block">{{ $message }}</div>
        @enderror
        @error('new_password')
          <div class="invalid-feedback d-block">{{ $message }}</div>
        @enderror
      </div>

      <div class="col-12">
        <label class="form-label fw-medium">Xác nhận mật khẩu <span class="text-danger" id="accPasswordConfirmRequired">*</span></label>
        <input type="password"
              class="form-control @error('password_confirmation') is-invalid @enderror @error('new_password_confirmation') is-invalid @enderror"
              name="password_confirmation" id="accPasswordConfirm" placeholder="Nhập lại mật khẩu" maxlength="72"
              autocomplete="new-password"
              oninput="this.classList.remove('is-invalid'); document.getElementById('accPassword').classList.remove('is-invalid')">
        @error('password_confirmation')
          <div class="invalid-feedback">{{ $message }}</div>
        @enderror
        @error('new_password_confirmation')
          <div class="invalid-feedback">{{ $message }}</div>
        @enderror
      </div>

      <div class="col-12">
        <label class="form-label fw-medium">Vai trò <span class="text-danger">*</span></label>
        <select class="form-select @error('role') is-invalid @enderror" name="role" id="accRole" required
                onchange="this.classList.remove('is-invalid')">
          <option value="">- Chọn vai trò -</option>
          @foreach ($roles as $role)
            <option value="{{ $role }}" {{ old('role') == $role ? 'selected' : '' }}>{{ $role }}</option>
          @endforeach
        </select>
        @error('role')
          <div class="invalid-feedback">{{ $message }}</div>
        @enderror
      </div>

      <x-ui.status-radio name="account_status" id-prefix="accStatus" class="col-12" />
    </div>
  </x-ui.form-modal>

  <x-ui.delete-modal noun="nhân viên" :base="url('master/employee')">
    <p class="text-danger small mt-1">Hành động này không thể hoàn tác.</p>
    <p id="deleteAccountWarning" class="text-warning small mt-1 d-none">
      <x-ui.icon name="cil-warning" size="sm" class="me-1" />
      Tài khoản đăng nhập của nhân viên này cũng sẽ bị xóa theo.
    </p>
  </x-ui.delete-modal>
@endsection

@push('scripts')
  @php
    $empReopen = $errors->hasAny(['code', 'name', 'phone_number', 'department_id', 'note', 'status'])
      ? [
          'id' => old('id') ?: null,
          'code' => (string) old('code', ''),
          'name' => (string) old('name', ''),
          'phone_number' => (string) old('phone_number', ''),
          'department_id' => old('department_id') ?: null,
          'note' => (string) old('note', ''),
          'status' => (int) old('status', 1),
          'lock_version' => old('lock_version') ?: null,
        ]
      : null;

    $employeeIndexConfig = [
      'routeStore' => route('master.employee.store'),
      'routeBase' => url('master/employee'),
      'routeCheckCode' => route('master.employee.checkCode'),
      'routeCheckUsername' => route('master.employee.account.checkUsername'),
      'empReopen' => $empReopen,
      'accountReopen' => $accountReopen ?? null,
    ];
  @endphp

  <script type="application/json" id="employee-index-config">@json($employeeIndexConfig)</script>
  @vite('resources/js/pages/employee-index.js')
@endpush
