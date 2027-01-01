import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
                'resources/js/crud-modal-helpers.js',
                'resources/js/number-input-guard.js',
                'resources/js/product/product-index.js',
                'resources/js/pages/employee-index.js',
                'resources/js/pages/reorder-rule-index.js',
                'resources/js/pages/putaway-rule-index.js',
                'resources/js/pages/stock-adjustment-form.js',
                'resources/js/pages/stock-issue-form.js',
                'resources/js/pages/stock-receipt-form.js',
                'resources/js/pages/stock-out-request-form.js',
                'resources/js/pages/stock-in-request-form.js',
            ],
            refresh: true,
        }),
    ],
});
