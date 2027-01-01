function onReady(fn) {
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', fn);
  } else {
    fn();
  }
}

function readConfig() {
  const el = document.getElementById('employee-index-config');
  if (!el) return null;
  try {
    return JSON.parse(el.textContent || '{}');
  } catch {
    return null;
  }
}

const config = readConfig();

if (config) {
  const {
    routeStore,
    routeBase,
    routeCheckCode,
    routeCheckUsername,
    empReopen = null,
    accountReopen = null,
  } = config;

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

  function openEmployeeModal(
    id = null,
    code = '',
    name = '',
    phone = '',
    departmentId = null,
    note = '',
    status = 1,
    keepErrors = false,
    lockVersion = null
  ) {
    const modal = new window.coreui.Modal(document.getElementById('employeeModal'));
    const form = document.getElementById('employeeForm');
    const title = document.getElementById('employeeModalLabel');
    const method = document.getElementById('empMethod');
    const codeEl = document.getElementById('empCode');

    window.setModalFormId('empFormId', id);

    if (!keepErrors) {
      form.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
      form.querySelectorAll('.invalid-feedback').forEach((el) => el.remove());
    }

    document.getElementById('empName').value = name;
    document.getElementById('empPhone').value = phone;

    const deptSelect = document.getElementById('empDepartment');
    const deptMatched = departmentId ? deptSelect.querySelector(`option[value="${departmentId}"]`) : null;
    if (deptMatched && deptMatched.dataset.inactive === '1') {
      deptMatched.classList.remove('d-none');
    }
    deptSelect.value = departmentId ?? '';

    document.getElementById('empNote').value = note;
    document.getElementById(status == 1 ? 'empStatusActive' : 'empStatusInactive').checked = true;

    if (id) {
      title.textContent = 'Chỉnh sửa nhân viên';
      form.action = `${routeBase}/${id}`;
      method.value = 'PUT';
      document.getElementById('empLockVersion').value = lockVersion ?? '';
      codeEl.value = code;
      codeEl.readOnly = true;
      codeEl.classList.add('bg-body-secondary');
    } else {
      title.textContent = 'Thêm nhân viên';
      form.action = routeStore;
      method.value = 'POST';
      if (!keepErrors) form.reset();
      document.getElementById('empLockVersion').value = '';
      codeEl.value = keepErrors ? code : '';
      codeEl.readOnly = false;
      codeEl.classList.remove('bg-body-secondary');
      if (!keepErrors) document.getElementById('empStatusActive').checked = true;
    }

    modal.show();
    setTimeout(() => (id ? document.getElementById('empName') : codeEl).focus(), 300);
  }

  async function checkEmployeeCodeUnique(inputEl, errorId) {
    const code = inputEl.value.trim();

    inputEl.classList.remove('is-invalid');
    clearFieldErrorEl(inputEl, errorId);
    if (!code || inputEl.readOnly) return;

    try {
      const res = await fetch(`${routeCheckCode}?code=${encodeURIComponent(code)}`, {
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
      });

      if (!res.ok) return;

      const data = await res.json();
      if (!document.body.contains(inputEl)) return;

      if (data.exists) {
        inputEl.classList.add('is-invalid');
        showFieldErrorEl(inputEl, errorId, 'Mã nhân viên đã tồn tại.');
      }
    } catch {}
  }

  function openAccountModal(empId, empName, empCode, account = null, keepErrors = false) {
    const modalEl = document.getElementById('accountModal');
    const modal = window.coreui.Modal.getOrCreateInstance(modalEl);
    const form = document.getElementById('accountForm');
    const title = document.getElementById('accountModalLabel');
    const method = document.getElementById('accMethod');
    const userEl = document.getElementById('accUsername');

    if (!keepErrors) {
      form.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
      form.querySelectorAll('.invalid-feedback').forEach((el) => {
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
    form.action = `${routeBase}/${empId}/account`;
    document.getElementById('accEmpName').textContent = empCode ? `${empName} (${empCode})` : empName;

    if (account) {
      title.textContent = 'Chỉnh sửa tài khoản';
      method.value = 'PUT';
      document.getElementById('accLockVersion').value = account.lock_version ?? '';

      userEl.disabled = true;
      userEl.removeAttribute('name');
      userEl.value = account.username;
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
      method.value = 'POST';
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

    window.focusOnShown(modalEl, account ? pwdEl : userEl);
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
      const res = await fetch(`${routeCheckUsername}?username=${encodeURIComponent(username)}`, {
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
      });

      if (!res.ok) return;

      const data = await res.json();

      if (
        !document.body.contains(inputEl)
        || inputEl.disabled
        || document.getElementById('accMethod')?.value !== 'POST'
        || inputEl.value.trim() !== username
      ) {
        return;
      }

      if (data.exists) {
        inputEl.classList.add('is-invalid');
        showFieldErrorEl(inputEl, errorId, 'Tên đăng nhập đã tồn tại.');
      }
    } catch {}
  }

  function toggleAccountWarning(hasAccount) {
    document.getElementById('deleteAccountWarning')?.classList.toggle('d-none', !hasAccount);
  }

  Object.assign(window, {
    openEmployeeModal,
    openAccountModal,
    checkEmployeeCodeUnique,
    checkAccountUsernameUnique,
    togglePasswordVisibility,
  });

  onReady(() => {
    const empCodeEl = document.getElementById('empCode');
    empCodeEl?.addEventListener('input', function () {
      window.sanitizeCodeInput(this);
      this.classList.remove('is-invalid');
      const errEl = document.getElementById('empCodeError');
      if (errEl) errEl.textContent = '';
    });

    const employeeForm = document.getElementById('employeeForm');
    employeeForm?.addEventListener('submit', (e) => {
      if (empCodeEl?.classList.contains('is-invalid')) {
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

      const btn = document.getElementById('empSubmitBtn');
      const spinner = document.getElementById('empSubmitSpinner');
      const label = document.getElementById('empSubmitLabel');

      btn.disabled = true;
      spinner.classList.remove('d-none');
      label.textContent = 'Đang lưu...';
    });

    document.getElementById('employeeModal')?.addEventListener('hidden.coreui.modal', () => {
      const btn = document.getElementById('empSubmitBtn');
      const spinner = document.getElementById('empSubmitSpinner');
      const label = document.getElementById('empSubmitLabel');

      btn.disabled = false;
      spinner.classList.add('d-none');
      label.textContent = 'Lưu';
    });

    const accountForm = document.getElementById('accountForm');
    accountForm?.addEventListener('submit', (e) => {
      const isCreate = document.getElementById('accMethod').value === 'POST';
      const userEl = document.getElementById('accUsername');
      const passEl = document.getElementById('accPassword');
      const passConfirmEl = document.getElementById('accPasswordConfirm');
      const roleEl = document.getElementById('accRole');

      [userEl, passEl, passConfirmEl, roleEl].forEach(clearFieldError);

      let firstInvalid = null;
      const markInvalid = (el, msg) => {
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
      } else if (passEl.value && passEl.value.length > 72) {
        markInvalid(passEl, 'Mật khẩu tối đa 72 ký tự.');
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
      }
    });

    document.addEventListener('click', (e) => {
      const editEmp = e.target.closest('[data-edit-employee]');
      if (editEmp) {
        const item = JSON.parse(editEmp.dataset.editEmployee);
        openEmployeeModal(
          item.id,
          item.code,
          item.name,
          item.phone_number,
          item.department_id,
          item.note,
          item.status,
          false,
          item.lock_version
        );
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
        window.confirmDelete(delEmp.dataset.deleteEmpId, delEmp.dataset.deleteEmpName);
      }
    });

    if (empReopen) {
      openEmployeeModal(
        empReopen.id,
        empReopen.code,
        empReopen.name,
        empReopen.phone_number,
        empReopen.department_id,
        empReopen.note,
        empReopen.status,
        true,
        empReopen.lock_version
      );
    }

    if (accountReopen) {
      openAccountModal(
        accountReopen.employee_id,
        accountReopen.employee_name,
        accountReopen.employee_code,
        accountReopen.account,
        true
      );
    }
  });
}
