(function () {
    'use strict';
    const form = document.querySelector('.typecho-pro-settings');
    if (!form) return;

    function pluginShowOptions() {
        const captcha = form.querySelector('[name="plugin_captcha"]:checked')?.value === '1';
        const code = form.querySelector('[name="plugin_captcha_types[]"][value="code"]:checked');
        form.querySelectorAll('[data-typecho-pro-captcha-field]').forEach(function (field) {
            field.hidden = !captcha || (field.hasAttribute('data-typecho-pro-code-field') && !code);
        });
    }

    const update = form.querySelector('[data-typecho-pro-update]');
    const updatePanel = form.querySelector('[data-plugin-update]')?.closest('.typecho-option');
    const submit = form.querySelector('.typecho-option-submit');
    if (update && updatePanel && submit) submit.after(update, updatePanel);

    form.addEventListener('change', pluginShowOptions);
    pluginShowOptions();
}());
