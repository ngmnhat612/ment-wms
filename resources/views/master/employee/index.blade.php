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
                name="password" id="accPassword" placeholder="Tối thiểu 8 ký tự" maxlength="500"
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
              name="password_confirmation" id="accPasswordConfirm" placeholder="Nhập lại mật khẩu" maxlength="500"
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
<script>
  const routeStore   = '{{ route('master.employee.store') }}';
  const routeBase    = '{{ url('master/employee') }}';
  const routeAccBase = '{{ url('master/employee') }}'; 

  function showFieldError(el, msg) {
    el.classList.add('is-invalid');
    const anchor = el.closest('.input-group') || el;
    let feedback = anchor.nextElementSibling;
    if (!feedback || !feedback.classList.contains('invalid-feedback')) {
      feedback = document.createElement('div');
      feedback.className = 'invalid-feedback d-block';
      anchor.insertAdjacentElement('afterend', feedback);
    }
    feedback.classList.add('d-block');
    feedback.textContent = msg;
  }

  function clearFieldError(el) {
    el.classList.remove('is-invalid');
  }

  function openEmployeeModal(id = null, code = '', name = '', phone = '', departmentId = null, note = '', status = 1, keepErrors = false, lockVersion = null) {
    const modal   = new coreui.Modal(document.getElementById('employeeModal'));
    const form    = document.getElementById('employeeForm');
    const title   = document.getElementById('employeeModalLabel');
    const method  = document.getElementById('empMethod');
    const codeEl  = document.getElementById('empCode');

    setModalFormId('empFormId', id);

    if (!keepErrors) {
      form.querySelectorAll('.is-invalid').forEach(el => el.classList.remove('is-invalid'));
      form.querySelectorAll('.invalid-feedback').forEach(el => el.remove());
    }

    document.getElementById('empName').value       = name;
    document.getElementById('empPhone').value      = phone;

    const deptSelect = document.getElementById('empDepartment');
    const deptMatched = departmentId ? deptSelect.querySelector(`option[value="${departmentId}"]`) : null;
    if (deptMatched && deptMatched.dataset.inactive === '1') {
      deptMatched.classList.remove('d-none');
    }
    deptSelect.value = departmentId ?? '';

    document.getElementById('empNote').value       = note;
    document.getElementById(status == 1 ? 'empStatusActive' : 'empStatusInactive').checked = true;

    if (id) {
      title.textContent = 'Chỉnh sửa nhân viên';
      form.action        = `${routeBase}/${id}`;
      method.value       = 'PUT';
      document.getElementById('empLockVersion').value = lockVersion ?? '';
      codeEl.value        = code;
      codeEl.readOnly      = true;
      codeEl.classList.add('bg-body-secondary');
    } else {
      title.textContent = 'Thêm nhân viên';
      form.action        = routeStore;
      method.value       = 'POST';
      if (!keepErrors) form.reset();
      document.getElementById('empLockVersion').value = '';
      codeEl.value         = keepErrors ? code : '';
      codeEl.readOnly      = false;
      codeEl.classList.remove('bg-body-secondary');
      if (!keepErrors) document.getElementById('empStatusActive').checked = true;
    }

    modal.show();
    setTimeout(() => (id ? document.getElementById('empName') : codeEl).focus(), 300);
  }

  document.getElementById('empCode').addEventListener('input', function () {
    sanitizeCodeInput(this);
    this.classList.remove('is-invalid');
    const errEl = document.getElementById('empCodeError');
    if (errEl) errEl.textContent = '';
  });

  async function checkEmployeeCodeUnique(inputEl, errorId) {
  const code = inputEl.value.trim();

  inputEl.classList.remove('is-invalid');
  clearFieldErrorEl(inputEl, errorId);
  if (!code || inputEl.readOnly) return;

  try {
    const res = await fetch(
      `{{ route('master.employee.checkCode') }}?code=${encodeURIComponent(code)}`,
      { headers: { 'X-Requested-With': 'XMLHttpRequest' } }
    );

    if (!res.ok) {
      console.error(
        `[checkEmployeeCodeUnique] AJAX thất bại: HTTP ${res.status} ${res.statusText}. ` +
        `Việc kiểm tra trùng mã lúc blur bị bỏ qua, backend sẽ chặn thật lúc Lưu.`
      );
      return;
    }

    const data = await res.json();

    if (!document.body.contains(inputEl)) return;

    if (data.exists) {
      inputEl.classList.add('is-invalid');
      showFieldErrorEl(inputEl, errorId, 'Mã nhân viên đã tồn tại.');
    }
  } catch (err) {
    console.error('[checkEmployeeCodeUnique] Lỗi khi gọi AJAX kiểm tra mã:', err);
  }
}

    function showFieldErrorEl(inputEl, errorId, msg) {
    let el = document.getElementById(errorId);
    if (!el) {
        el = document.createElement('div');
        el.className = 'invalid-feedback';
        el.id = errorId;
        inputEl.insertAdjacentElement('afterend', el);
    }
    el.textContent = msg;
    }

    function clearFieldErrorEl(inputEl, errorId) {
    const el = document.getElementById(errorId);
    if (el) el.textContent = '';
    }

  @if ($errors->hasAny(['code', 'name', 'phone_number', 'department_id', 'note', 'status']))
    @php
      $empReopenPayload = [
        'id' => old('id') ?: null,
        'code' => (string) old('code', ''),
        'name' => (string) old('name', ''),
        'phone_number' => (string) old('phone_number', ''),
        'department_id' => old('department_id') ?: null,
        'note' => (string) old('note', ''),
        'status' => (int) old('status', 1),
        'lock_version' => old('lock_version') ?: null,
      ];
    @endphp
    document.addEventListener('DOMContentLoaded', function () {
      const reopen = @json($empReopenPayload);
      openEmployeeModal(
        reopen.id,
        reopen.code,
        reopen.name,
        reopen.phone_number,
        reopen.department_id,
        reopen.note,
        reopen.status,
        true,
        reopen.lock_version
      );
    });
  @endif

  @if ($errors->hasAny(['username', 'password', 'password_confirmation', 'new_password', 'new_password_confirmation', 'role', 'account_status']))
    @php
      $errEmployeeId = old('employee_id') ?? request()->route('employee')?->id;
      $errEmployee   = $errEmployeeId ? \App\Models\Master\Employee::with('account.roles')->find($errEmployeeId) : null;
      $errAccount    = $errEmployee?->account;
      $accountReopen = [
        'employee_id' => $errEmployeeId ? (int) $errEmployeeId : null,
        'employee_name' => $errEmployee->name ?? '',
        'employee_code' => $errEmployee->code ?? '',
        'account' => $errAccount ? [
          'username' => $errAccount->username,
          'role' => old('role', $errAccount->getRoleNames()->first()),
          'status' => (int) old('account_status', $errAccount->status->value ?? 1),
          'lock_version' => old('lock_version', (int) ($errAccount->lock_version ?? 1)),
        ] : null,
      ];
    @endphp

    document.addEventListener('DOMContentLoaded', function () {
      const reopen = @json($accountReopen);
      openAccountModal(
        reopen.employee_id,
        reopen.employee_name,
        reopen.employee_code,
        reopen.account,
        true
      );
    });
  @endif

  document.getElementById('employeeForm').addEventListener('submit', function (e) {
    const empCodeEl = document.getElementById('empCode');
    if (empCodeEl.classList.contains('is-invalid')) {
      e.preventDefault();
      empCodeEl.focus();
      return;
    }

    const nameEl = document.getElementById('empName');
    const deptEl = document.getElementById('empDepartment');

    clearFieldError(nameEl);
    clearFieldError(deptEl);

    let firstInvalid = null;

    if (!nameEl.value.trim()) {
      showFieldError(nameEl, 'Vui lòng nhập họ và tên.');
      firstInvalid = firstInvalid || nameEl;
    }

    if (firstInvalid) {
      e.preventDefault();
      firstInvalid.focus();
      return;
    }

    const btn     = document.getElementById('empSubmitBtn');
    const spinner = document.getElementById('empSubmitSpinner');
    const label   = document.getElementById('empSubmitLabel');

    btn.disabled = true;
    spinner.classList.remove('d-none');
    label.textContent = 'Đang lưu...';
  });

  document.getElementById('employeeModal').addEventListener('hidden.coreui.modal', function () {
    const btn     = document.getElementById('empSubmitBtn');
    const spinner = document.getElementById('empSubmitSpinner');
    const label   = document.getElementById('empSubmitLabel');

    btn.disabled = false;
    spinner.classList.add('d-none');
    label.textContent = 'Lưu';
  });

  function openAccountModal(empId, empName, empCode, account = null, keepErrors = false) {
    const modalEl = document.getElementById('accountModal');
    const modal   = coreui.Modal.getOrCreateInstance(modalEl);
    const form    = document.getElementById('accountForm');
    const title   = document.getElementById('accountModalLabel');
    const method  = document.getElementById('accMethod');
    const userEl  = document.getElementById('accUsername');

    if (!keepErrors) {
      form.querySelectorAll('.is-invalid').forEach(el => el.classList.remove('is-invalid'));
      form.querySelectorAll('.invalid-feedback').forEach(el => {
        if (el.id) {
          el.textContent = '';
        } else {
          el.remove();
        }
      });
      form.reset();
    }

    const pwdEl = document.getElementById('accPassword');
    const pwdToggleBtn = document.getElementById('accPasswordToggleBtn');
    if (pwdEl) pwdEl.type = 'password';
    if (pwdToggleBtn) {
      pwdToggleBtn.classList.add('btn-secondary');
      pwdToggleBtn.classList.remove('btn-outline-secondary');
    }

    document.getElementById('accEmployeeId').value = empId;
    form.action = `${routeAccBase}/${empId}/account`;
    document.getElementById('accEmpName').textContent = empCode ? `${empName} (${empCode})` : empName;

    if (account) {
      title.textContent = 'Chỉnh sửa tài khoản';
      method.value       = 'PUT';
      document.getElementById('accLockVersion').value = account.lock_version ?? '';

      userEl.disabled = true;
      userEl.removeAttribute('name');
      userEl.value    = account.username;
      userEl.classList.remove('is-invalid');
      clearFieldErrorEl(userEl, 'accUsernameError');
      document.getElementById('accUsernameRequired').classList.add('d-none');

      document.getElementById('accPasswordLabel').innerHTML =
        'Mật khẩu mới <span class="text-body-secondary fw-normal">(để trống nếu không đổi)</span>';
      document.getElementById('accPassword').name = 'new_password';
      document.getElementById('accPasswordConfirm').name = 'new_password_confirmation';
      document.getElementById('accPasswordConfirmRequired').classList.add('d-none');

      document.getElementById('accRole').value = account.role;
      document.getElementById(account.status == 1 ? 'accStatusActive' : 'accStatusInactive').checked = true;
    } else {
      title.textContent = 'Thêm tài khoản';
      method.value       = 'POST';
      document.getElementById('accLockVersion').value = '';

      userEl.disabled = false;
      userEl.setAttribute('name', 'username');
      document.getElementById('accUsernameRequired').classList.remove('d-none');

      document.getElementById('accPasswordLabel').innerHTML = 'Mật khẩu <span class="text-danger">*</span>';
      document.getElementById('accPassword').name = 'password';
      document.getElementById('accPasswordConfirm').name = 'password_confirmation';
      document.getElementById('accPasswordConfirmRequired').classList.remove('d-none');

      document.getElementById('accStatusActive').checked = true;
    }

    focusOnShown(modalEl, account ? pwdEl : userEl);
    modal.show();
  }

  function togglePasswordVisibility(inputId, btnEl) {
    const input = document.getElementById(inputId);
    const isShowing = input.type === 'password';
    input.type = isShowing ? 'text' : 'password';
    btnEl.classList.toggle('btn-outline-secondary', isShowing);
    btnEl.classList.toggle('btn-secondary', !isShowing);
  }

  async function checkAccountUsernameUnique(inputEl, errorId) {
    const username = inputEl.value.trim();
    const isCreate = document.getElementById('accMethod')?.value === 'POST';

    inputEl.classList.remove('is-invalid');
    clearFieldErrorEl(inputEl, errorId);
    if (!isCreate || !username || inputEl.disabled) return;

    try {
      const res = await fetch(
        `{{ route('master.employee.account.checkUsername') }}?username=${encodeURIComponent(username)}`,
        { headers: { 'X-Requested-With': 'XMLHttpRequest' } }
      );

      if (!res.ok) {
        console.error(
          `[checkAccountUsernameUnique] AJAX thất bại: HTTP ${res.status} ${res.statusText}. ` +
          `Việc kiểm tra trùng tên đăng nhập lúc blur bị bỏ qua, backend sẽ chặn thật lúc Lưu.`
        );
        return;
      }

      const data = await res.json();

      if (
        !document.body.contains(inputEl) ||
        inputEl.disabled ||
        document.getElementById('accMethod')?.value !== 'POST' ||
        inputEl.value.trim() !== username
      ) {
        return;
      }

      if (data.exists) {
        inputEl.classList.add('is-invalid');
        showFieldErrorEl(inputEl, errorId, 'Tên đăng nhập đã tồn tại.');
      }
    } catch (err) {
      console.error('[checkAccountUsernameUnique] Lỗi khi gọi AJAX kiểm tra tên đăng nhập:', err);
    }
  }

  document.getElementById('accountForm').addEventListener('submit', function (e) {
    const isCreate      = document.getElementById('accMethod').value === 'POST';
    const userEl        = document.getElementById('accUsername');
    const passEl        = document.getElementById('accPassword');
    const passConfirmEl = document.getElementById('accPasswordConfirm');
    const roleEl        = document.getElementById('accRole');

    [userEl, passEl, passConfirmEl, roleEl].forEach(clearFieldError);

    let firstInvalid = null;
    const markInvalid = function (el, msg) {
      showFieldError(el, msg);
      firstInvalid = firstInvalid || el;
    };

    if (isCreate && !userEl.value.trim()) {
      markInvalid(userEl, 'Vui lòng nhập tên đăng nhập.');
    } else if (isCreate && !/^[a-z0-9@_.]+$/.test(userEl.value.trim())) {

      markInvalid(userEl, 'Tên đăng nhập chỉ được chứa chữ thường, số và các ký tự @ _ .');
    }

    if (isCreate && !passEl.value) {
      markInvalid(passEl, 'Vui lòng nhập mật khẩu.');
    } else if (passEl.value && passEl.value.length < 8) {
      markInvalid(passEl, 'Mật khẩu phải có ít nhất 8 ký tự.');
    }

    if (passEl.value && passEl.value !== passConfirmEl.value) {
      markInvalid(passConfirmEl, 'Xác nhận mật khẩu không khớp.');
    } else if (isCreate && !passConfirmEl.value) {
      markInvalid(passConfirmEl, 'Vui lòng xác nhận mật khẩu.');
    }

    if (!roleEl.value) {
      markInvalid(roleEl, 'Vui lòng chọn vai trò.');
    }

    if (firstInvalid) {
      e.preventDefault();
      firstInvalid.focus();
      return;
    }
  });

  function toggleAccountWarning(hasAccount) {
    document.getElementById('deleteAccountWarning').classList.toggle('d-none', !hasAccount);
  }

  document.addEventListener('click', (e) => {
    const editEmp = e.target.closest('[data-edit-employee]');
    if (editEmp) {
      const item = JSON.parse(editEmp.dataset.editEmployee);
      openEmployeeModal(item.id, item.code, item.name, item.phone_number, item.department_id, item.note, item.status, false, item.lock_version);
      return;
    }

    const editAcc = e.target.closest('[data-edit-account]');
    if (editAcc) {
      const item = JSON.parse(editAcc.dataset.editAccount);
      openAccountModal(item.id, item.name, item.code, item.account || null);
      return;
    }

    const delEmp = e.target.closest('[data-delete-emp-id]');
    if (delEmp) {
      toggleAccountWarning(delEmp.dataset.deleteEmpAccount === '1');
      confirmDelete(delEmp.dataset.deleteEmpId, delEmp.dataset.deleteEmpName);
    }
  });
</script>
@endpush
