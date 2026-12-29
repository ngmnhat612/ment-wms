<footer class="footer px-4">
    <div>MenT WMS &copy; 2026 - MenT Automation</div>
</footer>

<script src="{{ asset('vendor/coreui/js/coreui.bundle.min.js') }}"></script>

@vite('resources/js/number-input-guard.js')

@vite('resources/js/crud-modal-helpers.js')

<script src="{{ asset('vendor/coreui/simplebar/simplebar.min.js') }}"></script>

<script src="{{ asset('vendor/coreui/chartjs/chart.umd.js') }}"></script>
<script src="{{ asset('vendor/coreui/chartjs/coreui-chartjs.js') }}"></script>

<script>
(function () {
    function disableNativeValidationOnModals() {
        document.querySelectorAll('.modal form').forEach(function (form) {
            form.setAttribute('novalidate', 'novalidate');
        });
    }

    document.addEventListener('DOMContentLoaded', disableNativeValidationOnModals);
})();
</script>

@stack('scripts')
