(function () {
    'use strict';
    const panel = document.querySelector('[data-plugin-update]');
    if (!panel) return;
    const submit = panel.closest('form')?.querySelector('.typecho-option-submit');
    if (submit) submit.hidden = true; // Toolbar has no editable plugin settings.
    if (!window.fetch || !window.URLSearchParams) return;

    const check = panel.querySelector('[data-plugin-update-check]');
    const install = panel.querySelector('[data-plugin-update-install]');
    const confirmation = panel.querySelector('[data-plugin-update-confirm]');
    const current = panel.querySelector('[data-plugin-update-current]');
    const status = panel.querySelector('[data-plugin-update-status]');
    let ticket = null;

    async function pluginRequest(operation) {
        const data = new URLSearchParams({ plugin_update_action: operation });
        if (operation === 'install') data.set('plugin_update_ticket', ticket);
        const response = await fetch(panel.dataset.pluginUpdate, {
            method: 'POST', credentials: 'same-origin', redirect: 'error',
            headers: { Accept: 'application/json' }, body: data
        });
        if (!(response.headers.get('Content-Type') || '').includes('application/json')) {
            throw new Error('更新请求未完成，请刷新页面并确认登录状态。');
        }
        const result = await response.json();
        if (!response.ok || result.error) throw new Error(result.error || '更新请求失败，请稍后重试。');
        return result;
    }

    function pluginSetBusy(busy) {
        check.disabled = busy;
        install.disabled = busy;
    }

    check.disabled = false;
    check.addEventListener('click', async function () {
        pluginSetBusy(true);
        confirmation.hidden = true;
        ticket = null;
        status.textContent = '正在检查 GitHub 正式版…';
        try {
            const result = await pluginRequest('check');
            current.textContent = result.current;
            const summary = 'GitHub 最新正式版：' + result.latest + '。';
            ticket = result.ticket;
            if (ticket) {
                install.textContent = '更新至 ' + result.latest;
                confirmation.hidden = false;
            }
            status.textContent = summary + (!result.available ? '当前无需更新。' : (result.blocked || '有可安装的更新。'));
        } catch (error) {
            status.textContent = error instanceof TypeError ? '无法完成更新检查，请刷新页面或稍后重试。' : error.message;
        } finally {
            pluginSetBusy(false);
        }
    });

    install.addEventListener('click', async function () {
        if (!ticket) return;
        pluginSetBusy(true);
        status.textContent = '正在下载、校验并安装，请勿关闭页面…';
        try {
            const result = await pluginRequest('install');
            current.textContent = result.current;
            status.textContent = '已更新至 ' + result.current + '，旧版文件已备份。';
        } catch (error) {
            status.textContent = error instanceof TypeError ? '未收到安装结果，请重新检查当前版本。' : error.message;
        } finally {
            ticket = null;
            confirmation.hidden = true;
            pluginSetBusy(false);
            check.focus();
        }
    });
}());
