(function () {
    'use strict';

    const root = document.querySelector('[data-typecho-toolbar]');
    if (!root || !document.body) return;
    const bar = root.querySelector('[data-typecho-toolbar-bar]');
    const html = document.documentElement;
    document.body.insertBefore(root, document.body.firstChild);

    // The default is in-flow. Themes must explicitly opt in to a fixed bar and use its offset.
    if (bar && window.getComputedStyle(html).getPropertyValue('--typecho-toolbar-placement').trim() === 'fixed') {
        root.setAttribute('data-typecho-toolbar-pinned', '');
        function pluginMeasure() {
            const height = Math.ceil(bar.getBoundingClientRect().height) + 'px';
            root.style.setProperty('--typecho-toolbar-reserved-height', height);
            html.style.setProperty('--typecho-toolbar-offset', height);
        }
        pluginMeasure();
        if (typeof window.ResizeObserver === 'function') new ResizeObserver(pluginMeasure).observe(bar);
        else window.addEventListener('resize', pluginMeasure);
    }

    const link = root.querySelector('[data-typecho-toolbar-edit]');
    const editor = root.querySelector('[data-typecho-toolbar-editor]');
    if (!link || !editor || typeof editor.showModal !== 'function' || link.origin !== window.location.origin) return;
    link.setAttribute('aria-haspopup', 'dialog');
    link.setAttribute('aria-controls', editor.id);
    const frameHost = editor.querySelector('[data-typecho-toolbar-frame]');
    const status = editor.querySelector('[data-typecho-toolbar-status]');
    let frame = null;
    let loadingTimer;

    function pluginDispatch(name) {
        editor.dispatchEvent(new CustomEvent('typecho-toolbar:' + name, { bubbles: true }));
    }

    function pluginCreateFrame() {
        status.hidden = false;
        frame = document.createElement('iframe');
        frame.className = 'typecho-toolbar-frame';
        frame.title = 'Typecho ' + document.getElementById('typecho-toolbar-editor-title').textContent;
        frame.addEventListener('load', function () {
            window.clearTimeout(loadingTimer);
            const frameDocument = frame.contentDocument;
            if (!frameDocument || frameDocument.URL === 'about:blank') {
                status.textContent = '无法在弹窗中打开编辑器，请使用“新窗口打开”。';
                return;
            }
            status.hidden = true;
            frameDocument.addEventListener('keydown', function (event) {
                if (event.key === 'Escape' && !event.defaultPrevented && editor.open) {
                    event.preventDefault();
                    editor.close();
                }
            });
        });
        loadingTimer = window.setTimeout(function () {
            status.textContent = '编辑器加载较慢，可使用“新窗口打开”。';
        }, 15000);
        frame.src = link.href;
        frameHost.appendChild(frame);
    }

    link.addEventListener('click', function (event) {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        if (editor.open) { event.preventDefault(); return; }
        pluginDispatch('before-open');
        try { editor.showModal(); } catch (error) { return; }
        event.preventDefault();
        pluginDispatch('open');
        if (!frame) pluginCreateFrame();
    });
    editor.querySelector('[data-typecho-toolbar-close]').addEventListener('click', function () { editor.close(); });
    editor.addEventListener('close', function () {
        pluginDispatch('close');
        link.focus();
    });
    editor.querySelector('[data-typecho-toolbar-refresh]').addEventListener('click', function () {
        if (window.confirm('请先在编辑器中保存修改。刷新会重新加载当前页面，未保存的修改会丢失。确定刷新预览吗？')) {
            window.location.reload();
        }
    });
}());
