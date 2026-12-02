(function () {
    'use strict';
    document.querySelectorAll('[data-plugin-svg-captcha]').forEach(function (field) {
        if (field.dataset.bound === 'true') return;
        var scene = field.getAttribute('data-scene') || 'login';
        var text = document.querySelector('form textarea[name="text"]');
        var form = scene === 'login' ? document.querySelector('form[name="login"]')
            : (document.querySelector('#comment-form') || (text && text.form));
        if (!form) return;
        field.dataset.bound = 'true';
        var submit = form.querySelector('button[type="submit"], input[type="submit"]');
        if (!submit) return;
        var target = form.querySelector('.comment-form-footer, .submit') || submit;
        while (target.parentNode && target.parentNode !== form) target = target.parentNode;
        form.insertBefore(field, target);
        field.hidden = false;
        var id = field.querySelector('[name="plugin_captcha_id"]');
        var answer = field.querySelector('[name="plugin_captcha_answer"]');
        var image = field.querySelector('img');
        var refresh = field.querySelector('button');
        var status = field.querySelector('[role="status"]');
        var placeholder = field.querySelector('[data-captcha-placeholder]');
        if (!placeholder) {
            placeholder = document.createElement('span');
            placeholder.className = 'plugin-svg-captcha-placeholder';
            placeholder.setAttribute('aria-hidden', 'true');
            refresh.appendChild(placeholder);
        }
        var originalDisabled = submit.disabled;
        var ready = false, started = false, needsRenew = false, wasBusy = false, loading = false;
        var timer, cooldownTimer, expires = 0, cooldownUntil = 0, sequence = 0;
        var controller = null, imageUrl = null, pendingUrl = null;
        submit.disabled = true;
        field.dataset.state = 'loading';
        placeholder.textContent = '加载中…';
        status.textContent = '';
        status.hidden = true;

        function pluginBusy() { return form.getAttribute('aria-busy') === 'true' || form.dataset.submitting === 'true'; }
        function pluginVisible() { return field.getClientRects().length > 0; }
        function pluginMessage(value) { status.textContent = value; status.hidden = !value; }
        function pluginDiscardPending() {
            if (pendingUrl) URL.revokeObjectURL(pendingUrl);
            pendingUrl = null;
        }
        function pluginUpdateCooldown() {
            window.clearTimeout(cooldownTimer);
            var seconds = Math.max(0, Math.ceil((cooldownUntil - Date.now()) / 1000));
            refresh.disabled = loading || seconds > 0;
            if (field.dataset.state === 'cooldown') {
                if (seconds > 0) {
                    placeholder.textContent = seconds + ' 秒后重试';
                    pluginMessage('刷新过于频繁，请 ' + seconds + ' 秒后重试。');
                } else {
                    field.dataset.state = 'error';
                    placeholder.textContent = '点击重试';
                    pluginMessage('请点击图片重新获取验证码。');
                }
            }
            if (seconds > 0) cooldownTimer = window.setTimeout(pluginUpdateCooldown, Math.min(250, cooldownUntil - Date.now()));
            else if (needsRenew && pluginVisible() && !loading) pluginEnsure();
        }
        function pluginFail(value, state) {
            ready = false;
            loading = false;
            submit.disabled = true;
            refresh.removeAttribute('aria-busy');
            field.dataset.state = state || 'error';
            placeholder.textContent = '点击重试';
            pluginDiscardPending();
            pluginMessage(value);
            pluginUpdateCooldown();
        }
        function pluginRetryDelay(value) {
            var seconds = /^\d+$/.test(value || '') ? Number(value) : (Date.parse(value) - Date.now()) / 1000;
            return Number.isFinite(seconds) && seconds > 0 ? Math.ceil(seconds * 1000) : 1000;
        }
        function pluginLoad(previous) {
            if (loading) return;
            if (Date.now() < cooldownUntil) { pluginUpdateCooldown(); return; }
            ready = false;
            started = true;
            needsRenew = false;
            loading = true;
            expires = Date.now() + 300000;
            // 单页面也做节流；多标签页触发的服务端 429 仍按 Retry-After 处理。
            cooldownUntil = Date.now() + 1100;
            answer.value = '';
            submit.disabled = true;
            refresh.disabled = true;
            refresh.setAttribute('aria-busy', 'true');
            field.dataset.state = 'loading';
            placeholder.textContent = '加载中…';
            pluginMessage('正在加载验证码…');
            window.clearTimeout(timer);
            if (controller) controller.abort();
            pluginDiscardPending();
            var current = ++sequence;
            if (!window.fetch || !window.AbortController || !URL.createObjectURL) {
                pluginFail('当前浏览器无法加载验证码，请使用较新的浏览器。');
                return;
            }
            controller = new AbortController();
            var url = new URL(field.getAttribute('data-image-url'), window.location.href);
            url.searchParams.set('plugin_captcha_id', id.value);
            url.searchParams.set('plugin_captcha_scene', scene);
            var reducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            url.searchParams.set('plugin_captcha_motion', reducedMotion ? '0' : '1');
            if (previous) url.searchParams.set('plugin_captcha_previous', previous);
            timer = window.setTimeout(function () {
                if (current !== sequence) return;
                sequence++;
                controller.abort();
                pluginFail('验证码加载超时，请点击图片重试。');
            }, 10000);
            fetch(url.href, { credentials: 'same-origin', cache: 'no-store',
                headers: { Accept: 'image/svg+xml' }, signal: controller.signal
            }).then(function (response) {
                if (current !== sequence) return null;
                if (response.status === 429) {
                    window.clearTimeout(timer);
                    cooldownUntil = Date.now() + pluginRetryDelay(response.headers.get('Retry-After'));
                    pluginFail('', 'cooldown');
                    return null;
                }
                if (!response.ok || !(response.headers.get('Content-Type') || '').includes('image/svg+xml')) {
                    throw new Error(response.status === 403 ? '验证码设置已变更，请刷新页面重试。' : '验证码服务暂不可用，请稍后重试。');
                }
                return response.blob();
            }).then(function (blob) {
                if (!blob || current !== sequence) return;
                var candidateUrl = URL.createObjectURL(blob);
                pendingUrl = candidateUrl;
                var candidate = new Image();
                candidate.onload = function () {
                    if (current !== sequence) { URL.revokeObjectURL(candidateUrl); return; }
                    window.clearTimeout(timer);
                    var oldUrl = imageUrl;
                    imageUrl = candidateUrl;
                    pendingUrl = null;
                    image.src = imageUrl;
                    if (oldUrl) URL.revokeObjectURL(oldUrl);
                    ready = true;
                    loading = false;
                    field.dataset.state = 'ready';
                    submit.disabled = originalDisabled || pluginBusy();
                    refresh.removeAttribute('aria-busy');
                    pluginMessage(''); // 正常状态不显示位数、大小写或有效期说明。
                    pluginUpdateCooldown();
                };
                candidate.onerror = function () {
                    if (current !== sequence) return;
                    window.clearTimeout(timer);
                    pluginFail('验证码图片无法显示，请点击重试。');
                };
                candidate.src = candidateUrl;
            }).catch(function (error) {
                if (current !== sequence) return;
                window.clearTimeout(timer);
                pluginFail(error.message && error.message.indexOf('。') !== -1
                    ? error.message : '网络连接失败，请点击图片重试。');
            });
        }
        function pluginRenew() {
            if (loading) return;
            if (Date.now() < cooldownUntil) { pluginUpdateCooldown(); return; }
            if (!window.crypto || !window.crypto.getRandomValues) { window.location.reload(); return; }
            var previous = id.value;
            var bytes = new Uint8Array(16);
            window.crypto.getRandomValues(bytes);
            id.value = Array.prototype.map.call(bytes, function (value) {
                return ('0' + value.toString(16)).slice(-2);
            }).join('');
            pluginLoad(previous);
        }
        function pluginEnsure() {
            if (!pluginVisible()) return;
            if (needsRenew || (started && Date.now() >= expires)) pluginRenew();
            else if (!started) pluginLoad();
        }
        refresh.addEventListener('click', function () { pluginRenew(); answer.focus(); });
        form.addEventListener('submit', function (event) {
            if (!ready || Date.now() >= expires) {
                event.preventDefault();
                event.stopImmediatePropagation();
                needsRenew = started && Date.now() >= expires;
                pluginEnsure();
                answer.focus();
                return;
            }
            ready = false;
            if (scene === 'login') { submit.disabled = true; return; }
            window.setTimeout(function () {
                if (event.defaultPrevented && !pluginBusy()) { needsRenew = true; pluginEnsure(); }
            }, 0);
        }, true);
        if (scene === 'comment') {
            new MutationObserver(function () {
                if (pluginBusy()) wasBusy = true;
                else if (wasBusy) {
                    wasBusy = false;
                    ready = false;
                    needsRenew = true;
                    answer.value = '';
                    field.dataset.state = 'loading';
                    placeholder.textContent = '加载中…';
                    refresh.disabled = true;
                    submit.disabled = true;
                    pluginEnsure();
                }
            }).observe(form, { attributes: true, attributeFilter: ['aria-busy', 'data-submitting'] });
            form.addEventListener('plugin:captcha-refresh', function () { needsRenew = true; ready = false; pluginEnsure(); });
            if (window.IntersectionObserver) {
                new IntersectionObserver(function (entries) {
                    if (entries.some(function (entry) { return entry.isIntersecting; })) pluginEnsure();
                }).observe(field);
            } else pluginLoad();
        }
        window.addEventListener('pageshow', function (event) {
            if (event.persisted) { needsRenew = true; ready = false; pluginEnsure(); }
        });
        window.addEventListener('pagehide', function (event) {
            if (event.persisted) return;
            sequence++;
            if (controller) controller.abort();
            window.clearTimeout(timer);
            window.clearTimeout(cooldownTimer);
            pluginDiscardPending();
            if (imageUrl) URL.revokeObjectURL(imageUrl);
        });
        pluginEnsure();
    });
}());
