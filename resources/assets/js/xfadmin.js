/*!
 * XfAdmin 前端运行时（纯原生 JS，无 Node.js 依赖）
 *
 * 职责：
 *  1. 自动扫描 [data-xf] 元素并按 data-xf-config 初始化对应插件
 *  2. 动态按需加载 CSS/JS（去重：同一资源全局最多加载一次）
 *  3. 对 AJAX 注入的新内容可调用 XFAdmin.scan(root) 增量初始化
 *  4. 提供 XFAdmin.toast / XFAdmin.confirm 等便捷交互 API
 */
(function (global) {
    'use strict';

    var XFAdmin = {
        version: '1.0.9',
        widgets: {},
        destroyers: {},          // 组件名 => 销毁函数（见 XFAdmin.register 第三参）
        instances: new WeakMap(), // el => 组件实例
        _meta: new WeakMap(),     // el => { name }，销毁时用于定位 destroyer
        _loaded: {},
        _readyQueue: []
    };

    /* preloader 兜底：必须在文件最前面独立注册。
     * #preloader 是覆盖全屏的不透明遮罩（z-index 极高），若本文件后续任何顶层代码抛错
     * 导致注册逻辑没有执行到，整页将永久不可用。这里用自包含 IIFE 提前兜底。 */
    (function () {
        function xfHidePreloader() {
            var el = document.getElementById('preloader');
            if (!el || el.dataset.xfHidden) return;
            el.dataset.xfHidden = '1';
            el.style.opacity = '0';
            el.style.transition = 'opacity .35s ease';
            setTimeout(function () { if (el.parentNode) el.parentNode.removeChild(el); }, 380);
        }
        if (document.getElementById('preloader')) {
            global.addEventListener('load', xfHidePreloader);
            setTimeout(xfHidePreloader, 3000);
        }
    })();

    /* 禁止框架（app.js）在"首次访问"时自动弹出主题定制面板：
     * openCustomizer 于 DOMContentLoaded 检查 __user_has_visited__，
     * 本脚本在其之前同步执行，预置标记即可避免遮罩覆盖全页打断用户。 */
    try { localStorage.setItem('__user_has_visited__', 'true'); } catch (e) { /* 隐私模式下忽略 */ }

    /* 注册 DOM 就绪后执行的回调（重复注册 / 已就绪均安全） */
    XFAdmin.onReady = function (fn) {
        if (typeof fn !== 'function') return;
        if (document.readyState !== 'loading') {
            try { fn(); } catch (e) { console.error('[XFAdmin] onReady', e); }
        } else {
            XFAdmin._readyQueue.push(fn);
        }
    };

    /* ------------------------------------------------------------------
     * 资源动态加载（去重）
     * ---------------------------------------------------------------- */
    function absUrl(url) {
        var a = document.createElement('a');
        a.href = url;
        return a.href;
    }

    XFAdmin.loadStyle = function (href) {
        var key = absUrl(href);
        if (XFAdmin._loaded[key]) return XFAdmin._loaded[key];
        // 检查页面已有的 link
        var exists = Array.prototype.some.call(document.querySelectorAll('link[rel="stylesheet"]'), function (l) {
            return l.href === key;
        });
        if (exists) return (XFAdmin._loaded[key] = Promise.resolve());
        var link = document.createElement('link');
        link.rel = 'stylesheet';
        link.href = href;
        var promise = null;
        promise = new Promise(function (resolve, reject) {
            link.onload = resolve;
            link.onerror = function (error) {
                // 加载失败时清除缓存并移除失败节点，允许后续调用重试（避免一次网络抖动导致永久失效）
                if (XFAdmin._loaded[key] === promise) delete XFAdmin._loaded[key];
                if (link.parentNode) link.parentNode.removeChild(link);
                reject(error);
            };
            document.head.appendChild(link);
        });
        XFAdmin._loaded[key] = promise;
        return promise;
    };

    XFAdmin.loadScript = function (src) {
        var key = absUrl(src);
        if (XFAdmin._loaded[key]) return XFAdmin._loaded[key];
        var exists = Array.prototype.some.call(document.querySelectorAll('script[src]'), function (s) {
            return s.src === key;
        });
        if (exists) return (XFAdmin._loaded[key] = Promise.resolve());
        var script = document.createElement('script');
        script.src = src;
        var promise = null;
        promise = new Promise(function (resolve, reject) {
            script.onload = resolve;
            script.onerror = function (error) {
                if (XFAdmin._loaded[key] === promise) delete XFAdmin._loaded[key];
                if (script.parentNode) script.parentNode.removeChild(script);
                reject(error);
            };
            document.head.appendChild(script);
        });
        XFAdmin._loaded[key] = promise;
        return promise;
    };

    /** 顺序加载一组 JS + 并行加载一组 CSS */
    XFAdmin.load = function (css, js) {
        var cssP = (css || []).map(XFAdmin.loadStyle);
        var jsP = (js || []).reduce(function (chain, src) {
            return chain.then(function () { return XFAdmin.loadScript(src); });
        }, Promise.resolve());
        return Promise.all(cssP.concat([jsP]));
    };

    /* ------------------------------------------------------------------
     * 组件扫描与初始化
     * ---------------------------------------------------------------- */
    /* jQuery 依赖缺失告警：select2 / daterangepicker / summernote / jstree 四个插件依赖 jQuery，
     * 未引入时此前直接 return 且无任何输出，排查困难。同一依赖全局只提示一次。 */
    var __xfWarnedDep = {};
    function xfWarnMissingDep(name) {
        if (__xfWarnedDep[name]) return;
        __xfWarnedDep[name] = 1;
        console.warn('[XfAdmin] 组件 ' + name + ' 依赖 jQuery 及对应插件，当前未加载，已跳过初始化。'
            + '如不需要该插件请从组件配置中移除，否则请引入 jquery 与该插件资源。');
    }

    /**
     * 注册组件初始化器。
     *
     * @param {string}   name       组件名（对应 data-xf="name"）
     * @param {Function} initFn     初始化函数 (el, cfg) => instance?
     * @param {Function} [destroyFn] 销毁函数 (el, instance)；未提供时，
     *                               若 initFn 返回的对象带 destroy() 则自动调用。
     *                               带定时器/全局监听的组件务必提供，避免 SPA/AJAX 场景下泄漏。
     */
    XFAdmin.register = function (name, initFn, destroyFn) {
        XFAdmin.widgets[name] = initFn;
        // 未显式提供销毁函数时，默认调用实例返回的 destroy()，
        // 让 XFAdmin.destroyers 完整反映所有组件的销毁能力，便于外部审计。
        XFAdmin.destroyers[name] = typeof destroyFn === 'function'
            ? destroyFn
            : function (el, inst) {
                if (inst && typeof inst.destroy === 'function') inst.destroy();
            };
    };

    /** 销毁单个已初始化组件：调用其 destroy 钩子并复位初始化标记 */
    XFAdmin.destroy = function (el) {
        if (!el) return;
        var meta = XFAdmin._meta.get(el);
        var name = meta && meta.name;
        var inst = XFAdmin.instances.get(el);
        var fn = (name && XFAdmin.destroyers[name]) || null;
        try {
            if (fn) fn(el, inst);
            else if (inst && typeof inst.destroy === 'function') inst.destroy();
            else if (typeof inst === 'function') inst();
        } catch (e) {
            console.warn('[XfAdmin] 销毁组件失败: ' + name, e);
        }
        XFAdmin.instances.delete(el);
        XFAdmin._meta.delete(el);
        el.__xfInited = false;
    };

    /** 销毁某子树内全部已初始化组件（AJAX 替换内容前调用，避免 setInterval / 全局监听泄漏） */
    XFAdmin.destroyWithin = function (root) {
        root = root || document;
        if (root.nodeType === 1 && root.hasAttribute && root.hasAttribute('data-xf') && root.__xfInited) {
            XFAdmin.destroy(root);
        }
        Array.prototype.forEach.call(root.querySelectorAll('[data-xf]'), function (el) {
            if (el.__xfInited) XFAdmin.destroy(el);
        });
    };

    function readConfig(el) {
        var raw = el.getAttribute('data-xf-config');
        if (!raw) return {};
        try { return JSON.parse(raw); } catch (e) {
            console.warn('[XfAdmin] data-xf-config JSON 解析失败', el, e);
            return {};
        }
    }

    /* 转义用户数据用于 HTML 上下文，防止存储型 XSS（DataTable 模板列 / 徽章列） */
    function escapeHtml(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    XFAdmin.escapeHtml = escapeHtml;

    /* 链接白名单：服务端配置 / AJAX 响应里的 URL 进入 href 或 location.href 前统一校验，
     * 拦截 javascript:/vbscript:/data:text/html 等可执行伪协议，放行 http(s)、协议相对、
     * 根相对、锚点与 mailto/tel。非法输入一律回退占位值（不抛异常、不产生 goto 语句）。 */
    function safeLink(value, fallback) {
        var empty = fallback == null ? '#' : fallback;
        var candidate = String(value == null ? '' : value).trim();
        if (candidate === '') return empty;
        if (/^(?:https?:)?\/\//i.test(candidate)
            || candidate.charAt(0) === '/'
            || candidate.charAt(0) === '#'
            || /^(?:mailto:|tel:)/i.test(candidate)) {
            return candidate;
        }
        return empty;
    }
    XFAdmin.safeLink = safeLink;

    /* 用于 location.href 的同源跳转白名单：只放行本站根相对路径与同源绝对地址，
     * 阻止响应包 data.url 把管理员跳转到外部钓鱼站。 */
    function safeRedirect(value) {
        var candidate = String(value == null ? '' : value).trim();
        if (candidate === '' || /^(?:javascript|vbscript|data|blob|file):/i.test(candidate)) return '';
        if (candidate.charAt(0) === '/') {
            return candidate.slice(0, 2) === '//' ? '' : candidate;
        }
        try {
            // 相对路径（如 'admin/save'）同样解析为同源地址
            var target = new URL(candidate, global.location.href);
            return target.origin === global.location.origin
                ? (target.pathname + target.search + target.hash)
                : '';
        } catch (error) {
            return '';
        }
    }
    XFAdmin.safeRedirect = safeRedirect;

    /* CSS 类 token 白名单：variant/size 等拼进 class 的值必须受限，防止逃逸属性。 */
    function safeToken(value, fallback, allowed) {
        var candidate = String(value == null ? '' : value);
        if (allowed && allowed.indexOf(candidate) < 0) return fallback;
        if (!allowed && !/^[A-Za-z0-9_-]+$/.test(candidate)) return fallback;
        return candidate || fallback;
    }
    XFAdmin.safeToken = safeToken;

    /* Bootstrap 语义色白名单：渲染器的 variant/color 直接进入 class，必须枚举校验。 */
    var XF_VARIANTS = ['primary', 'secondary', 'success', 'danger', 'warning', 'info', 'light', 'dark'];
    XFAdmin.iconClass = function (value) {
        return String(value == null ? '' : value).replace(/[^A-Za-z0-9_\- ]/g, '').replace(/\s+/g, ' ').trim();
    };

    /* 安全 querySelector：配置里的选择器可能不合法，直接调用会抛异常中断整个初始化循环。 */
    function safeQuery(selector, root) {
        if (typeof selector !== 'string' || selector === '') return null;
        try { return (root || document).querySelector(selector); } catch (error) { return null; }
    }
    XFAdmin.safeQuery = safeQuery;

    /* 弹窗尺寸白名单：data-xf-size 等属性由浏览器解码后传入，直接拼进 innerHTML 的
     * class 属性会逃逸出属性造成 XSS（如 `" onmouseover="alert(1)`）。
     * 因此统一走枚举白名单，非法值一律回落 'lg'；'md' 为历史合法值（Bootstrap 默认宽度）。 */
    var XF_DIALOG_SIZES = ['sm', 'lg', 'xl', 'fullscreen'];
    function dialogSize(value) {
        if (value === 'md') return 'md';
        return XF_DIALOG_SIZES.indexOf(value) >= 0 ? value : 'lg';
    }
    XFAdmin.dialogSize = dialogSize;

    /* {field} / {a.b.c} 占位符插值（值经 HTML 转义） */
    XFAdmin.tpl = function (tpl, row) {
        return String(tpl == null ? '' : tpl).replace(/\{(\w+(?:\.\w+)*)\}/g, function (_, path) {
            var v = path.split('.').reduce(function (o, k) { return o == null ? '' : o[k]; }, row || {});
            return escapeHtml(v == null ? '' : v);
        });
    };

    /* {field} 占位符插值（原样输出，不做 HTML 转义；用于 HTML 属性拼接前统一 escapeHtml 一次，避免双重转义） */
    function tplRaw(tpl, row) {
        return String(tpl == null ? '' : tpl).replace(/\{(\w+(?:\.\w+)*)\}/g, function (_, path) {
            var v = path.split('.').reduce(function (o, k) { return o == null ? '' : o[k]; }, row || {});
            return v == null ? '' : String(v);
        });
    }
    XFAdmin.tplRaw = tplRaw;

    /* 读取 CSRF Token（Laravel <meta name="csrf-token">，可选） */
    XFAdmin.csrf = function () {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    };

    /**
     * 统一 AJAX 请求（自动携带 CSRF / JSON 解析 / 错误 toast）
     * XFAdmin.request('/api/xx', { method: 'POST', data: {...}, silent: false })
     *   => Promise<{ok, status, data}>
     */
    XFAdmin.request = function (url, opts) {
        opts = opts || {};
        // 所有请求地址统一收敛为同源路径，阻断响应/属性注入的 javascript: 与跨域外带
        var requestUrl = safeRedirect(url);
        if (requestUrl === '') {
            return Promise.resolve({
                ok: false, status: 0, data: { message: '非法请求地址' },
                error: new Error('[XFAdmin] 拒绝非同源或危险协议的请求: ' + String(url))
            });
        }
        url = requestUrl;
        var method = (opts.method || 'GET').toUpperCase();
        if (['GET', 'POST', 'PUT', 'PATCH', 'DELETE'].indexOf(method) < 0) method = 'POST';
        var headers = Object.assign({
            'X-Requested-With': 'XMLHttpRequest',
            'Accept': 'application/json'
        }, opts.headers || {});
        var init = { method: method, headers: headers, credentials: 'same-origin' };
        if (method !== 'GET' && method !== 'HEAD') {
            var token = XFAdmin.csrf();
            if (token) headers['X-CSRF-TOKEN'] = token;
            if (opts.data instanceof FormData) {
                init.body = opts.data;
            } else if (opts.data != null) {
                headers['Content-Type'] = 'application/json;charset=utf-8';
                init.body = JSON.stringify(opts.data);
            }
        }
        var ctrl;
        if (typeof AbortController !== 'undefined') {
            ctrl = new AbortController();
            init.signal = ctrl.signal;
            var timeout = parseInt(opts.timeout, 10);
            if (timeout > 0) setTimeout(function () { ctrl.abort(); }, timeout);
        }
        // 解析响应：opts.raw 时直接返回文本；非 JSON 自动退化为 {message}
        var parse = function (res) {
            if (opts.raw) return res.text().then(function (t) { return { __raw: t }; });
            return res.json().catch(function () { return res.text().then(function (t) { return { __raw: t }; }); });
        };
        return fetch(url, init).then(function (res) {
            return parse(res).then(function (data) {
                if (data && data.__raw !== undefined) {
                    if (opts.raw) return { ok: res.ok, status: res.status, data: { __raw: data.__raw }, raw: data.__raw };
                    data = { message: res.statusText || ('请求失败(' + res.status + ')') };
                }
                var result = {
                    ok: res.ok, status: res.status,
                    data: data,
                    errors: (data && data.errors) || null
                };
                if (!res.ok && !opts.silent) {
                    var msg = (data && (data.message || data.msg)) || ('请求失败(' + res.status + ')');
                    XFAdmin.toast({ body: msg, variant: 'danger' });
                }
                return result;
            });
        }).catch(function (err) {
            if (err && err.name === 'AbortError') {
                if (!opts.silent) XFAdmin.toast({ body: '请求超时，请稍后重试', variant: 'danger' });
                return { ok: false, status: 408, data: { message: '请求超时' }, error: err };
            }
            if (!opts.silent) XFAdmin.toast({ body: '网络错误，请稍后重试', variant: 'danger' });
            return { ok: false, status: 0, data: {}, error: err };
        });
    };

    /* ------------------------------------------------------------------
     * 表单响应规范化处理：统一 toast 提示 + url 跳转（3 秒等待）+ 500 异常。
     * 用法：XFAdmin.handleFormResponse(res, { form, onSuccess, onError })
     *  - res: { ok, status, data }（来自 XFAdmin.request / fetch 后的封装）
     *  - res.data.message/msg：成功或失败提示文案（缺省用状态文案）
     *  - res.data.url：存在时提示后等待 3 秒再跳转（页面级跳转；弹窗内提交请自行处理）
     *  - 500/非 2xx 且 data 无 message 时，提示“请求异常(500)”等信息
     * ------------------------------------------------------------------ */
    XFAdmin.handleFormResponse = function (res, cfg) {
        cfg = cfg || {};
        res = res || {};
        var data = res.data || {};
        var msg = data.message || data.msg || '';
        var form = cfg.form || null;

        // 字段级校验错误回填（422 等）：把 errors 映射到对应 input 并展示 invalid-feedback
        function fillFieldErrors(errors) {
            if (!form || !errors) return '';
            var firstErr = '';
            Object.keys(errors).forEach(function (k) {
                var input = safeQuery('[name="' + idSafe(k) + '"]', form);
                if (input) {
                    input.classList.add('is-invalid');
                    var m = Array.isArray(errors[k]) ? errors[k][0] : errors[k];
                    firstErr = firstErr || m;
                    var fb = document.createElement('div');
                    fb.className = 'invalid-feedback xf-field-error';
                    fb.textContent = m;
                    input.parentNode.insertBefore(fb, input.nextSibling);
                } else if (!firstErr) {
                    firstErr = Array.isArray(errors[k]) ? errors[k][0] : errors[k];
                }
            });
            return firstErr;
        }
        function clearFieldErrors() {
            if (!form) return;
            Array.prototype.forEach.call(form.querySelectorAll('.is-invalid'), function (el) { el.classList.remove('is-invalid'); });
            Array.prototype.forEach.call(form.querySelectorAll('.invalid-feedback.xf-field-error'), function (el) { el.remove(); });
        }

        if (res.ok) {
            clearFieldErrors();
            var okMsg = msg || '保存成功';
            XFAdmin.toast({ body: okMsg, variant: 'success' });
            if (cfg.onSuccess) cfg.onSuccess(res);
            // 跳转地址必须同源：响应 data.url 与前端兜底 data-xf-redirect 都不可信
            var redirectUrl = safeRedirect(data.url);
            var redirectFromForm = false;
            if (redirectUrl === '' && form && form.getAttribute && form.getAttribute('data-xf-redirect')) {
                redirectUrl = safeRedirect(form.getAttribute('data-xf-redirect'));
                redirectFromForm = redirectUrl !== '';
            }
            if (redirectUrl !== '') {
                // 响应携带跳转地址：提示后等待指定毫秒再跳转（默认 3 秒；
                // 可通过表单 data-xf-redirect-delay 调整，例如登录页设为 600ms 更顺滑）
                var rd = redirectFromForm ? 1200 : ((form && form.getAttribute) ? parseInt(form.getAttribute('data-xf-redirect-delay'), 10) : NaN);
                if (isNaN(rd) || rd < 0) { rd = 3000; }
                setTimeout(function () { window.location.href = redirectUrl; }, rd);
            } else if (form && form.getAttribute('data-xf-reset') !== null && form.getAttribute('data-xf-reset') !== '0') {
                // Form 组件在 reset=true 时输出空属性（""），旧实现只识别 "1" 导致 reset 从不生效
                form.reset();
            } else if (!cfg.noReload) {
                // 无跳转地址：默认刷新当前页（可通过 noReload 关闭）
                setTimeout(function () { window.location.reload(); }, 1200);
            }
            return true;
        }
        // 失败分支
        if (res.errors) {
            var ferr = fillFieldErrors(res.errors);
            XFAdmin.toast({ body: ferr || msg || '表单校验失败', variant: 'danger' });
            if (cfg.onError) cfg.onError(res);
            return false;
        }
        var errMsg;
        if (res.status === 500) {
            errMsg = '请求异常(500)：' + (msg || '服务器内部错误');
        } else if (res.status === 422) {
            errMsg = msg || '表单校验失败';
        } else if (res.status === 419) {
            errMsg = msg || '页面已过期，请刷新后重试（CSRF 校验失败）';
        } else if (res.status === 0) {
            errMsg = msg || '网络错误，请稍后重试';
        } else {
            errMsg = msg || ('请求失败(' + (res.status || '未知') + ')');
        }
        XFAdmin.toast({ body: errMsg, variant: 'danger' });
        if (cfg.onError) cfg.onError(res);
        return false;
    };

    /* 纯表单（无 data-xf-remote）的 AJAX 提交已废弃：统一通过 data-xf-remote 走 bindRemoteForms。
     * 这里保留 XFAdmin.register('form') 仅用于触发浏览器原生校验样式（需要 data-xf-remote 的表单
     * 由 bindRemoteForms 接管 submit，不会二次触发此处）。若某表单既无 data-xf-remote 又想 AJAX，
     * 请改用 data-xf-remote。 */

    /* 复制到剪贴板（navigator.clipboard 优先，textarea 兜底） */
    XFAdmin.copyText = function (text, tip) {
        function done() { XFAdmin.toast({ body: tip || '已复制！', variant: 'success', delay: 1500 }); }
        if (navigator.clipboard && window.isSecureContext) {
            return navigator.clipboard.writeText(text).then(done).catch(function () { fallback(); });
        }
        fallback();
        function fallback() {
            var ta = document.createElement('textarea');
            ta.value = text;
            ta.style.cssText = 'position:fixed;opacity:0;';
            document.body.appendChild(ta);
            ta.select();
            try { document.execCommand('copy'); done(); } catch (e) { /* noop */ }
            ta.remove();
        }
    };

    /* DataTables 中文语言包（缺省内置，可被配置覆盖） */
    XFAdmin.dtLanguage = {
        processing: '处理中...',
        lengthMenu: '每页 _MENU_ 条',
        zeroRecords: '没有匹配的记录',
        info: '第 _START_ 至 _END_ 条，共 _TOTAL_ 条',
        infoEmpty: '共 0 条记录',
        infoFiltered: '（由 _MAX_ 条记录过滤）',
        search: '搜索:',
        emptyTable: '表中数据为空',
        loadingRecords: '载入中...',
        // 分页按钮与 INSPINIA 模板一致，使用 Tabler 箭头图标（模板全部 DataTable 均如此）；
        // 保留 title 以兼顾可访问性与中文语义。
        paginate: {
            first: '<i class="ti ti-chevrons-left" title="首页"></i>',
            previous: '<i class="ti ti-chevron-left" title="上一页"></i>',
            next: '<i class="ti ti-chevron-right" title="下一页"></i>',
            last: '<i class="ti ti-chevrons-right" title="末页"></i>'
        },
        aria: { sortAscending: ': 升序排列', sortDescending: ': 降序排列' },
        select: { rows: { _: '已选择 %d 行', 0: '', 1: '已选择 1 行' } },
        buttons: { copy: '复制', csv: 'CSV', excel: 'Excel', print: '打印', pdf: 'PDF', colvis: '列显示', copyTitle: '已复制到剪贴板', copySuccess: { _: '已复制 %d 行', 1: '已复制 1 行' } }
    };

    /* ------------------------------------------------------------------
     * DataTable 富单元格渲染器（可通过 XFAdmin.cellRenderers.xxx 扩展）
     * 每个渲染器：function (data, row, cfg, meta) => html 字符串
     * ---------------------------------------------------------------- */
    function str(v) { return v == null ? '' : String(v); }

    // 二维码库：统一使用 UTF-8 字节编码，支持中文等非 ASCII 内容
    if (typeof qrcode === 'function' && qrcode.stringToBytesFuncs && qrcode.stringToBytesFuncs['UTF-8']) {
        qrcode.stringToBytes = qrcode.stringToBytesFuncs['UTF-8'];
    }

    XFAdmin.cellRenderers = {
        /* 纯文本（转义） */
        text: function (d) { return escapeHtml(d); },

        /* 自定义徽章：cfg = {variant, dot, pill, icon, text, soft}
         * d 可为字符串（直接显示）或 {text, variant, icon} 对象 */
        badge: function (d, row, cfg) {
            var label = d, variant = safeToken((cfg && cfg.variant) || 'primary', 'primary', XF_VARIANTS), icon = (cfg && cfg.icon) || '', dot = cfg && cfg.dot, pill = cfg && cfg.pill !== false, soft = cfg && cfg.soft !== false;
            if (d && typeof d === 'object') {
                label = d.text != null ? d.text : '';
                variant = safeToken(d.variant || variant, 'primary', XF_VARIANTS);
                icon = d.icon || icon;
                if (d.dot != null) dot = d.dot;
                if (d.pill === false) pill = false;
                if (d.soft === false) soft = false;
            }
            var cls = 'badge' + (pill ? ' rounded-pill' : '') + ' ' + (soft ? 'badge-soft-' : 'bg-') + variant;
            var inner = (dot ? '<span class="xf-dot xf-dot-' + variant + '"></span>' : '') +
                (icon ? '<i class="' + escapeHtml(XFAdmin.iconClass ? XFAdmin.iconClass(icon) : icon) + '"></i> ' : '') + escapeHtml(label);
            return '<span class="' + cls + '">' + inner + '</span>';
        },

        /* 状态胶囊：在 badge 基础上带左侧状态点（语义化状态展示）
         * cfg = {variant, text, icon, map} —— map: {值:variant} 按数据值取色 */
        statusPill: function (d, row, cfg) {
            var variant = safeToken((cfg && cfg.variant) || 'secondary', 'secondary', XF_VARIANTS);
            if (cfg && cfg.map && d != null) {
                var key = String(d);
                if (cfg.map[key] != null) variant = safeToken(cfg.map[key], 'secondary', XF_VARIANTS);
                else if (cfg.map['*'] != null) variant = safeToken(cfg.map['*'], 'secondary', XF_VARIANTS);
            }
            var label = (cfg && cfg.text) || d;
            var icon = cfg && cfg.icon ? (cfg.icon[key || '*'] || '') : '';
            return '<span class="badge rounded-pill ' + (cfg && cfg.soft !== false ? 'badge-soft-' : 'bg-') + variant + '">' +
                '<span class="xf-status-dot xf-status-dot-' + variant + '"></span>' +
                (icon ? '<i class="' + icon + ' me-1"></i>' : '') + escapeHtml(label) + '</span>';
        },

        /* 优先级展示：cfg = {high, medium, low} 等级名映射；d 为 low/medium/high 或数值 */
        priority: function (d, row, cfg) {
            var map = { high: ['高', 'danger', 'ti ti-arrow-up'], medium: ['中', 'warning', 'ti ti-equal'], low: ['低', 'success', 'ti ti-arrow-down'] };
            var key = d;
            if (typeof d === 'number') { key = d >= 7 ? 'high' : (d >= 4 ? 'medium' : 'low'); }
            else { key = String(d).toLowerCase(); }
            var m = map[key] || (cfg && cfg[key] ? cfg[key] : ['普通', 'secondary', 'ti ti-minus']);
            return '<span class="badge badge-soft-' + m[1] + '"><i class="' + m[2] + ' me-1"></i>' + escapeHtml(m[0]) + '</span>';
        },

        /* 评分（支持半星）：cfg = {max:5}；d 为数值（允许小数） */
        rate: function (d, row, cfg) {
            var max = (cfg && cfg.max) || 5;
            var v = parseFloat(d) || 0;
            var html = '<span class="xf-rate" title="' + v.toFixed(1) + ' / ' + max + '">';
            for (var i = 1; i <= max; i++) {
                if (v >= i) html += '<i class="ti ti-star-filled text-warning"></i>';
                else if (v >= i - 0.5) html += '<i class="ti ti-star-half-filled text-warning"></i>';
                else html += '<i class="ti ti-star text-muted"></i>';
            }
            html += ' <span class="small text-muted ms-1">' + v.toFixed(1) + '</span></span>';
            return html;
        },

        /* 时长：d 为秒数（或 "1h2m" 字符串），格式化为 人类可读时长 */
        duration: function (d, row, cfg) {
            var s = parseInt(d, 10);
            if (isNaN(s)) return escapeHtml(d);
            var prefix = '';
            if (s < 0) { prefix = '-'; s = -s; }
            var dd = Math.floor(s / 86400), hh = Math.floor((s % 86400) / 3600), mm = Math.floor((s % 3600) / 60), ss = s % 60;
            var parts = [];
            if (dd) parts.push(dd + '天');
            if (hh) parts.push(hh + '时');
            if (mm) parts.push(mm + '分');
            if (ss || parts.length === 0) parts.push(ss + '秒');
            return '<span class="xf-duration">' + prefix + parts.join('') + '</span>';
        },

        /* 货币：cfg = {symbol:'¥', decimals:2, color} */
        currency: function (d, row, cfg) {
            var num = parseFloat(d);
            if (isNaN(num)) return escapeHtml(d);
            var sym = (cfg && cfg.symbol) || '¥';
            var dec = (cfg && cfg.decimals != null) ? cfg.decimals : 2;
            var str = num.toLocaleString('zh-CN', { minimumFractionDigits: dec, maximumFractionDigits: dec });
            var neg = num < 0;
            var color = (cfg && cfg.color) ? ' style="color:' + cfg.color + '"' : '';
            return '<span class="xf-currency"' + color + '>' + (neg ? '-' : '') + sym + str.replace('-', '') + '</span>';
        },

        /* JSON 字段格式化展示（折叠的 <pre>） */
        json: function (d, row, cfg) {
            if (d == null) return '';
            var txt;
            try { txt = typeof d === 'string' ? d : JSON.stringify(d, null, 2); }
            catch (e) { txt = String(d); }
            return '<button type="button" class="btn btn-sm btn-soft-secondary xf-json-toggle" data-json="' + escapeHtml(txt) + '">' +
                '<i class="ti ti-braces"></i> 查看</button>';
        },

        /* 独立复制按钮（点击复制到剪贴板） */
        copyBtn: function (d, row, cfg) {
            return '<button type="button" class="btn btn-sm btn-soft-light xf-copy-btn" data-copy="' + escapeHtml(d) + '" title="复制">' +
                '<i class="ti ti-copy"></i></button>';
        },

        /* 按钮式链接：cfg = {url, text, variant, icon, target, confirm} */
        linkBtn: function (d, row, cfg) {
            var url = XFAdmin.tpl((cfg && cfg.url) || '#', row || {});
            var text = (cfg && cfg.text) || d;
            var variant = (cfg && cfg.variant) || 'primary';
            var icon = (cfg && cfg.icon) ? '<i class="' + cfg.icon + ' me-1"></i>' : '';
            var target = (cfg && cfg.target) ? ' target="' + cfg.target + '"' : '';
            var confirm = (cfg && cfg.confirm) ? ' data-xf-confirm="' + escapeHtml(cfg.confirm) + '"' : '';
            return '<a href="' + escapeHtml(url) + '" class="btn btn-sm btn-soft-' + variant + '"' + target + confirm + '>' + icon + escapeHtml(text) + '</a>';
        },

        /* 迷你条（单值横向条，表内迷你进度）：cfg = {max, variant, showVal} */
        miniBar: function (d, row, cfg) {
            var max = (cfg && cfg.max) || 100;
            var v = parseFloat(d) || 0;
            var pct = max ? Math.max(0, Math.min(100, (v / max) * 100)) : 0;
            var variant = (cfg && cfg.variant) || 'primary';
            var showVal = cfg && cfg.showVal !== false;
            return '<div class="xf-mini-bar"><div class="xf-mini-bar-fill bg-' + variant + '" style="width:' + pct + '%"></div>' +
                (showVal ? '<span class="xf-mini-bar-val">' + escapeHtml(d) + '</span>' : '') + '</div>';
        },

        /* 带阈值色映射的进度条：cfg = {thresholds:[{max:30,variant:'danger'},...], variant, showVal} */
        progressBar: function (d, row, cfg) {
            var v = parseFloat(d) || 0;
            var pct = Math.max(0, Math.min(100, v));
            var variant = (cfg && cfg.variant) || 'primary';
            if (cfg && Array.isArray(cfg.thresholds)) {
                for (var i = 0; i < cfg.thresholds.length; i++) {
                    if (v <= cfg.thresholds[i].max) { variant = cfg.thresholds[i].variant; break; }
                }
            }
            var showVal = cfg && cfg.showVal !== false;
            return '<div class="progress xf-progress" style="height:6px">' +
                '<div class="progress-bar bg-' + variant + '" style="width:' + pct + '%"></div></div>' +
                (showVal ? '<div class="small text-muted mt-1">' + escapeHtml(d) + (cfg && cfg.suffix || '') + '</div>' : '');
        },

        /* 迷你火花线（sparkline）：d 为逗号分隔数字或数组；cfg = {variant, width, height} */
        sparkbar: function (d, row, cfg) {
            var arr = Array.isArray(d) ? d : String(d).split(',').map(function (x) { return parseFloat(x) || 0; });
            if (!arr.length) return '';
            var w = (cfg && cfg.width) || 80, h = (cfg && cfg.height) || 24;
            var max = Math.max.apply(null, arr), min = Math.min.apply(null, arr);
            var range = (max - min) || 1;
            var step = arr.length > 1 ? w / (arr.length - 1) : w;
            var pts = arr.map(function (v, i) { return (i * step) + ',' + (h - ((v - min) / range) * h); }).join(' ');
            var variant = (cfg && cfg.variant) || 'primary';
            return '<svg class="xf-sparkbar" width="' + w + '" height="' + h + '" viewBox="0 0 ' + w + ' ' + h + '">' +
                '<polyline points="' + pts + '" fill="none" stroke="var(--bs-' + variant + ') " stroke-width="2" ' +
                'style="stroke:var(--bs-' + variant + ')" /></svg>';
        },

        /* 热力格（单格颜色深浅表示强度）：d 为 0~1 或数值；cfg = {max, palette} */
        heatmap: function (d, row, cfg) {
            var max = (cfg && cfg.max) || 100;
            var v = parseFloat(d) || 0;
            var pct = max ? Math.max(0, Math.min(1, v / max)) : 0;
            var palette = (cfg && cfg.palette) || ['#e8f0fe', '#9cc1f5', '#3e60d5', '#1e3a8a'];
            var idx = Math.min(palette.length - 1, Math.floor(pct * palette.length));
            return '<span class="xf-heatmap-cell" style="background:' + palette[idx] + ';color:' +
                (pct > 0.6 ? '#fff' : '#333') + '">' + escapeHtml(d) + '</span>';
        },

        /* 排名徽章：d 为 1..N；前三名特殊样式 */
        ranking: function (d, row, cfg) {
            var n = parseInt(d, 10);
            if (isNaN(n)) return escapeHtml(d);
            var variant = n === 1 ? 'warning' : (n === 2 ? 'secondary' : (n === 3 ? 'danger' : 'light'));
            var icon = n <= 3 ? '<i class="ti ti-trophy ' + (n === 1 ? 'text-warning' : '') + '"></i> ' : '';
            return '<span class="badge rounded-pill bg-' + variant + ' xf-ranking">' + icon + '#' + n + '</span>';
        },

        /* 步骤进度（横向小步骤条）：d 为已完成步数或当前步索引；cfg = {steps:['a','b','c'], variant} */
        progressSteps: function (d, row, cfg) {
            var steps = (cfg && cfg.steps) || [];
            var cur = parseInt(d, 10) || 0;
            if (!steps.length) return escapeHtml(d);
            var variant = (cfg && cfg.variant) || 'primary';
            var html = '<div class="xf-steps-mini">';
            steps.forEach(function (s, i) {
                var done = i < cur, active = i === cur;
                html += '<span class="xf-step-dot ' + (done ? 'done bg-' + variant : (active ? 'active border-' + variant : '')) + '"></span>';
                if (i < steps.length - 1) html += '<span class="xf-step-line ' + (done ? 'bg-' + variant : '') + '"></span>';
            });
            html += '</div>';
            return html;
        },

        /* 渐变数值（按值大小显示渐变文字色）：cfg = {from, to} */
        gradient: function (d, row, cfg) {
            var v = parseFloat(d) || 0;
            var from = (cfg && cfg.from) || '#3e60d5', to = (cfg && cfg.to) || '#e83e8c';
            return '<span class="xf-gradient-val" style="background:linear-gradient(90deg,' + from + ',' + to + ');' +
                '-webkit-background-clip:text;background-clip:text;color:transparent;font-weight:600">' + escapeHtml(d) + '</span>';
        },

        /* 标签输入展示（只读）：d 为逗号串或数组；cfg = {variant} */
        tagInput: function (d, row, cfg) {
            var arr = Array.isArray(d) ? d : String(d).split(',');
            var variant = (cfg && cfg.variant) || 'soft-secondary';
            return arr.filter(function (x) { return x !== ''; }).map(function (x) {
                return '<span class="badge rounded-pill bg-' + variant + ' me-1">' + escapeHtml(x) + '</span>';
            }).join('');
        },

        /* 单元格输入框：cfg = {size, url(可选，change 时 PATCH 提交), placeholder} */
        input: function (d, row, cfg) {
            return '<input type="text" class="form-control form-control-' + (cfg.size || 'sm') + ' xf-cell-input" value="' + escapeHtml(d) +
                '"' + (cfg.placeholder ? ' placeholder="' + escapeHtml(cfg.placeholder) + '"' : '') +
                (cfg.url ? ' data-xf-url="' + escapeHtml(XFAdmin.tpl(cfg.url, row)) + '"' : '') +
                ' data-xf-field="' + escapeHtml(cfg.field || '') + '" data-xf-id="' + escapeHtml(row && (row.id != null ? row.id : '') || '') + '">';
        },

        /* 带复制按钮的输入框 */
        copy: function (d, row, cfg) {
            var v = escapeHtml(d);
            return '<div class="input-group input-group-sm flex-nowrap xf-cell-copy" style="min-width:120px">' +
                '<input type="text" class="form-control" value="' + v + '" readonly>' +
                '<button type="button" class="btn btn-soft-secondary" data-xf-copy="' + v + '" title="复制"><i class="ti ti-copy"></i></button></div>';
        },

        /* IP 地址：等宽字体 + 点击复制 */
        ip: function (d) {
            var v = escapeHtml(d);
            if (!v) return '<span class="text-muted">-</span>';
            return '<span class="font-monospace badge bg-light text-dark border xf-pointer" data-xf-copy="' + v + '" title="点击复制">' + v + '</span>';
        },

        /* 状态开关：cfg = {url({id} 占位), field, on: 1, off: 0} */
        switch: function (d, row, cfg) {
            var on = cfg.on !== undefined ? cfg.on : 1;
            var checked = String(d) === String(on) || d === true;
            return '<div class="form-check form-switch d-inline-block mb-0">' +
                '<input type="checkbox" class="form-check-input xf-cell-switch" role="switch"' + (checked ? ' checked' : '') +
                (cfg.url ? ' data-xf-url="' + escapeHtml(XFAdmin.tpl(cfg.url, row)) + '"' : '') +
                ' data-xf-field="' + escapeHtml(cfg.field || '') + '" data-xf-on="' + escapeHtml(str(on)) + '" data-xf-off="' + escapeHtml(str(cfg.off !== undefined ? cfg.off : 0)) +
                '" data-xf-id="' + escapeHtml(row && (row.id != null ? row.id : '') || '') + '"></div>';
        },

        /* 标签组：值为数组或逗号分隔字符串；cfg = {variant / variants: [...轮换色]} */
        tags: function (d, row, cfg) {
            var arr = Array.isArray(d) ? d : str(d).split(/[,，;；]/);
            var palette = cfg.variants || ['primary', 'success', 'info', 'warning', 'secondary'];
            var html = '';
            arr.forEach(function (t, i) {
                t = String(t).trim();
                if (!t) return;
                var v = cfg.variant || palette[i % palette.length];
                html += '<span class="badge bg-' + v + '-subtle text-' + v + ' me-1">' + escapeHtml(t) + '</span>';
            });
            return html || '<span class="text-muted">-</span>';
        },

        /* 颜色块：值为 #hex / rgb() */
        color: function (d) {
            var v = escapeHtml(d);
            if (!v) return '<span class="text-muted">-</span>';
            return '<span class="d-inline-flex align-items-center gap-1 xf-pointer" data-xf-copy="' + v + '" title="点击复制">' +
                '<span class="d-inline-block rounded border" style="width:1.2em;height:1.2em;background:' + v + '"></span>' +
                '<code>' + v + '</code></span>';
        },

        /* 图片：cfg = {height, rounded, circle} */
        image: function (d, row, cfg) {
            var v = escapeHtml(d);
            if (!v) return '<span class="text-muted">-</span>';
            var cls = cfg.circle ? 'rounded-circle' : (cfg.rounded === false ? '' : 'rounded');
            return '<img src="' + v + '" class="' + cls + '" style="height:' + (cfg.height || 32) + 'px" loading="lazy" alt="">';
        },

        /* 头像 + 名称：cfg = {name_field} */
        avatar: function (d, row, cfg) {
            var name = escapeHtml(cfg.name_field ? row[cfg.name_field] : '');
            var img = d ? '<img src="' + escapeHtml(d) + '" class="rounded-circle me-1" style="width:28px;height:28px;object-fit:cover" alt="">'
                : '<span class="avatar-xs bg-primary-subtle text-primary rounded-circle d-inline-flex align-items-center justify-content-center me-1" style="width:28px;height:28px">' + escapeHtml(String(name || '?').charAt(0).toUpperCase()) + '</span>';
            return '<span class="d-inline-flex align-items-center">' + img + name + '</span>';
        },

        /* 进度条：cfg = {variant, striped, max} */
        progress: function (d, row, cfg) {
            var pct = Math.max(0, Math.min(100, Math.round((parseFloat(d) || 0) / (cfg.max || 100) * 100)));
            var variant = cfg.variant || (pct >= 80 ? 'success' : pct >= 40 ? 'info' : 'warning');
            return '<div class="d-flex align-items-center gap-2" style="min-width:100px">' +
                '<div class="progress flex-grow-1" style="height:6px"><div class="progress-bar bg-' + variant + (cfg.striped ? ' progress-bar-striped' : '') + '" style="width:' + pct + '%"></div></div>' +
                '<small class="text-muted">' + pct + '%</small></div>';
        },

        /* 布尔：√ / × 图标 */
        bool: function (d) {
            var truthy = d === true || d === 1 || d === '1' || d === 'true' || d === 'yes' || d === 'on';
            return truthy ? '<i class="ti ti-circle-check-filled text-success fs-5"></i>'
                : '<i class="ti ti-circle-x-filled text-danger fs-5"></i>';
        },

        /* 链接：cfg = {href({占位}), target, text} */
        link: function (d, row, cfg) {
            var href = cfg.href ? XFAdmin.tpl(cfg.href, row) : escapeHtml(d);
            var text = cfg.text ? XFAdmin.tpl(cfg.text, row) : escapeHtml(d);
            if (!href) return '<span class="text-muted">-</span>';
            return '<a href="' + href + '"' + (cfg.target ? ' target="' + escapeHtml(cfg.target) + '"' : '') + ' class="link-primary">' + text + '</a>';
        },

        /* 代码片段 */
        code: function (d) {
            var v = escapeHtml(d);
            return v ? '<code class="xf-pointer" data-xf-copy="' + v + '" title="点击复制">' + v + '</code>' : '<span class="text-muted">-</span>';
        },

        /* 日期时间：cfg = {ago: true 显示相对时间} */
        datetime: function (d, row, cfg) {
            var v = str(d);
            if (!v) return '<span class="text-muted">-</span>';
            if (cfg.ago) {
                var t = new Date(v.replace(/-/g, '/')).getTime();
                if (!isNaN(t)) {
                    var diff = Math.floor((Date.now() - t) / 1000);
                    var ago = diff < 60 ? '刚刚' : diff < 3600 ? Math.floor(diff / 60) + ' 分钟前'
                        : diff < 86400 ? Math.floor(diff / 3600) + ' 小时前'
                        : diff < 2592000 ? Math.floor(diff / 86400) + ' 天前' : v.slice(0, 10);
                    return '<span title="' + escapeHtml(v) + '">' + escapeHtml(ago) + '</span>';
                }
            }
            return '<span class="text-nowrap">' + escapeHtml(v) + '</span>';
        },

        /* 金额：cfg = {prefix: '¥', decimals: 2} */
        money: function (d, row, cfg) {
            var n = parseFloat(d) || 0;
            var s = n.toFixed(cfg.decimals !== undefined ? cfg.decimals : 2).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
            return '<span class="font-monospace' + (n < 0 ? ' text-danger' : '') + '">' + escapeHtml(cfg.prefix !== undefined ? cfg.prefix : '¥') + s + '</span>';
        },

        /* 截断长文本：cfg = {length: 30} */
        truncate: function (d, row, cfg) {
            var v = str(d);
            var len = cfg.length || 30;
            if (v.length <= len) return escapeHtml(v);
            return '<span title="' + escapeHtml(v) + '">' + escapeHtml(v.slice(0, len)) + '…</span>';
        },

        /* 星级评分：cfg = {max: 5} */
        rating: function (d, row, cfg) {
            var max = cfg.max || 5;
            var n = Math.max(0, Math.min(max, parseFloat(d) || 0));
            var html = '<span class="text-warning text-nowrap">';
            for (var i = 1; i <= max; i++) {
                html += '<i class="ti ti-star' + (i <= n ? '-filled' : (i - n < 1 ? '-half-filled' : '')) + '"></i>';
            }
            return html + '</span>';
        },

        /* 图标：值即图标类名；或 cfg = {map: {value: 'ti ti-xxx text-success'}} 映射 */
        icon: function (d, row, cfg) {
            if (cfg.map) {
                var cls = XFAdmin.iconClass(cfg.map[d]);
                return cls ? '<i class="' + escapeHtml(cls) + ' fs-5"></i>' : escapeHtml(d);
            }
            var iconCls = XFAdmin.iconClass(d);
            return iconCls ? '<i class="' + escapeHtml(iconCls) + ' fs-4" title="' + escapeHtml(iconCls) + '"></i>' : '<span class="text-muted">-</span>';
        },

        /* 百分比：cfg = {decimals: 1, bar: true, variant: 'primary'}（bar=true 时进度条+数值） */
        percent: function (d, row, cfg) {
            var n = parseFloat(d) || 0;
            var txt = n.toFixed(cfg.decimals == null ? 1 : cfg.decimals) + '%';
            if (cfg.bar === false) return '<span class="fw-medium">' + txt + '</span>';
            var variant = cfg.variant || (n >= 80 ? 'success' : n >= 50 ? 'info' : n >= 30 ? 'warning' : 'danger');
            return '<div class="d-flex align-items-center gap-2" style="min-width:110px">' +
                '<div class="progress flex-grow-1" style="height:6px"><div class="progress-bar bg-' + escapeHtml(variant) + '" style="width:' + Math.max(0, Math.min(100, n)) + '%"></div></div>' +
                '<span class="small text-muted">' + txt + '</span></div>';
        },

        /* 枚举映射：cfg.map = {value: {label:'待审核', color:'warning', icon:'ti ti-clock'}} 或 {value: '标签'} */
        'enum': function (d, row, cfg) {
            var m = (cfg.map || {})[d];
            if (m == null) return escapeHtml(str(d));
            if (typeof m === 'string') return '<span class="badge badge-soft-secondary">' + escapeHtml(m) + '</span>';
            var color = m.color || 'secondary';
            return '<span class="badge badge-soft-' + escapeHtml(color) + '">' +
                (m.icon ? '<i class="' + escapeHtml(m.icon) + ' me-1"></i>' : '') + escapeHtml(m.label || str(d)) + '</span>';
        },

        /* 邮箱（mailto 链接） / 电话（tel 链接） / 外链 URL */
        email: function (d) {
            var v = str(d);
            return v ? '<a href="mailto:' + escapeHtml(v) + '" class="text-body"><i class="ti ti-mail text-muted me-1"></i>' + escapeHtml(v) + '</a>' : '<span class="text-muted">-</span>';
        },
        phone: function (d) {
            var v = str(d);
            return v ? '<a href="tel:' + escapeHtml(v) + '" class="text-body font-monospace"><i class="ti ti-phone text-muted me-1"></i>' + escapeHtml(v) + '</a>' : '<span class="text-muted">-</span>';
        },
        url: function (d, row, cfg) {
            var v = str(d);
            if (!v) return '<span class="text-muted">-</span>';
            var show = v.replace(/^https?:\/\//, '');
            var len = cfg.length || 32;
            if (show.length > len) show = show.slice(0, len) + '…';
            return '<a href="' + escapeHtml(v) + '" target="_blank" rel="noopener" title="' + escapeHtml(v) + '">' + escapeHtml(show) + ' <i class="ti ti-external-link fs-12"></i></a>';
        },

        /* 用户单元格：头像+姓名+副标题。cfg = {avatar:'avatar_field', sub:'email_field', url:'/users/{id}'} */
        user: function (d, row, cfg) {
            var name = escapeHtml(str(d));
            var av = cfg.avatar ? row[cfg.avatar] : (row.avatar || row.photo || '');
            var sub = cfg.sub ? escapeHtml(str(row[cfg.sub] == null ? '' : row[cfg.sub])) : '';
            var img = av
                ? '<span class="avatar avatar-xs flex-shrink-0"><img src="' + escapeHtml(av) + '" class="img-fluid rounded-circle" alt=""></span>'
                : '<span class="avatar avatar-xs flex-shrink-0"><span class="avatar-title rounded-circle bg-primary-subtle text-primary fw-bold">' + escapeHtml(str(d).charAt(0).toUpperCase()) + '</span></span>';
            var text = '<div class="d-flex flex-column lh-sm"><span class="fw-medium">' + name + '</span>' + (sub ? '<span class="text-muted fs-12">' + sub + '</span>' : '') + '</div>';
            var inner = '<div class="d-flex align-items-center gap-2 text-nowrap">' + img + text + '</div>';
            return cfg.url ? '<a href="' + XFAdmin.tpl(cfg.url, row) + '" class="text-body">' + inner + '</a>' : inner;
        },

        /* 多图缩略：值为数组或逗号分隔字符串。cfg = {max: 3, size: 28} */
        images: function (d, row, cfg) {
            var list = Array.isArray(d) ? d : str(d).split(',').filter(Boolean);
            if (!list.length) return '<span class="text-muted">-</span>';
            var max = cfg.max || 3, size = cfg.size || 28;
            var html = '<div class="d-flex align-items-center xf-cell-images">';
            list.slice(0, max).forEach(function (src) {
                html += '<img src="' + escapeHtml(String(src).trim()) + '" alt="" style="width:' + size + 'px;height:' + size + 'px" class="rounded border object-fit-cover">';
            });
            if (list.length > max) html += '<span class="badge badge-soft-secondary ms-1">+' + (list.length - max) + '</span>';
            return html + '</div>';
        },

        /* 数字：千分位。cfg = {decimals: 0, prefix: '', suffix: ''} */
        number: function (d, row, cfg) {
            var n = parseFloat(d);
            if (isNaN(n)) return '<span class="text-muted">-</span>';
            var s = n.toFixed(cfg.decimals || 0).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
            return '<span class="font-monospace">' + escapeHtml((cfg.prefix || '') + s + (cfg.suffix || '')) + '</span>';
        },

        /* 文件大小：字节数自动换算 KB/MB/GB */
        filesize: function (d) {
            var n = parseFloat(d);
            if (isNaN(n)) return '<span class="text-muted">-</span>';
            var units = ['B', 'KB', 'MB', 'GB', 'TB'], i = 0;
            while (n >= 1024 && i < units.length - 1) { n /= 1024; i++; }
            return '<span class="font-monospace">' + (i ? n.toFixed(1) : n) + ' ' + units[i] + '</span>';
        },

        /* 二维码（qr）：d 为内容字符串（URL / 文本），或 {text, size, ec, color, bg, download}
         * 依赖全局 qrcode 库（qrcode-generator）。ec 纠错级别 L/M/Q/H，size 像素，color/bg 前景/背景色。
         * 已统一 UTF-8 编码，支持中文等非 ASCII 内容。点击单元格放大查看；
         * 若内容为 http(s) 链接且 download!==false 额外显示「打开链接」按钮。 */
        qr: function (d, row, cfg) {
            if (d == null || d === '') return '<span class="text-muted">-</span>';
            var opt = (typeof d === 'object' && d !== null) ? d : {};
            var text = opt.text != null ? opt.text : (opt.url != null ? opt.url : (typeof d === 'string' ? d : ''));
            text = XFAdmin.tpl(String(text || ''), row);
            if (!text) return '<span class="text-muted">-</span>';
            var size = parseInt(opt.size || cfg.size || 88, 10) || 88;
            var ec = String(opt.ec || cfg.ec || 'M').toUpperCase();
            if (!/^[LMQH]$/.test(ec)) ec = 'M';
            var color = escapeHtml(opt.color || cfg.color || '#000000');
            var bg = escapeHtml(opt.bg || cfg.bg || '#ffffff');
            if (typeof qrcode !== 'function') {
                return '<span class="text-muted" title="二维码库未加载">' + escapeHtml(text.slice(0, 20)) + '</span>';
            }
            try {
                var qr = qrcode(0, ec);
                qr.addData(text);
                qr.make();
                var svg = qr.createSvgTag(2, 4, '', '')
                    .replace(/width="\d+px"/, 'width="100%"')
                    .replace(/height="\d+px"/, 'height="100%"')
                    .replace('fill="white"', 'fill="' + bg + '"')
                    .replace('fill="black"', 'fill="' + color + '"');
                var html = '<span class="xf-cell-qr" style="width:' + size + 'px;height:' + size + 'px;max-width:100%"'
                    + ' data-xf-qr="' + escapeHtml(text) + '" title="点击放大" role="button" tabindex="0">' + svg + '</span>';
                if (opt.download !== false && /^https?:/i.test(text)) {
                    html += ' <a class="btn btn-sm btn-soft-primary xf-qr-open" href="' + escapeHtml(text) + '" target="_blank" rel="noopener" title="打开链接"><i class="ti ti-external-link"></i></a>';
                }
                return html;
            } catch (e) {
                return '<span class="text-danger" title="' + escapeHtml(String((e && e.message) || e)) + '">QR 生成失败</span>';
            }
        },

        /* 文件：d 可为字符串 url，或 {url, name, size, icon}
         * 渲染为「图标 + 文件名 + 人类可读大小 + 下载按钮」，点击下载或新标签页打开 */
        file: function (d, row, cfg) {
            if (d == null || d === '') return '<span class="text-muted">-</span>';
            var f = (typeof d === 'string') ? { url: d } : (d || {});
            var url = f.url ? XFAdmin.tpl(f.url, row) : '';
            if (!url) return '<span class="text-muted">-</span>';
            var name = f.name ? XFAdmin.tpl(f.name, row) : (f.url || '').split('/').pop();
            var ext = (name.split('.').pop() || '').toLowerCase();
            var icon = f.icon || (/^(pdf)$/.test(ext) ? 'ti ti-file-type-pdf'
                : /^(doc|docx)$/.test(ext) ? 'ti ti-file-type-doc'
                : /^(xls|xlsx|csv)$/.test(ext) ? 'ti ti-file-type-xls'
                : /^(zip|rar|7z|tar|gz)$/.test(ext) ? 'ti ti-file-zip'
                : /^(png|jpe?g|gif|webp|svg)$/.test(ext) ? 'ti ti-photo'
                : /^(mp4|webm|mov|avi)$/.test(ext) ? 'ti ti-movie'
                : 'ti ti-file');
            var size = (f.size != null && f.size !== '') ? XFAdmin.cellRenderers.filesize(f.size) : '';
            var dl = (cfg.download !== false)
                ? '<a class="btn btn-sm btn-soft-secondary ms-2 xf-file-dl" href="' + escapeHtml(url) + '"'
                    + (f.download !== false ? ' download' : ' target="_blank"') + ' title="下载"><i class="ti ti-download"></i></a>'
                : '';
            return '<span class="d-inline-flex align-items-center gap-2">' +
                '<i class="' + escapeHtml(icon) + ' fs-5 text-secondary"></i>' +
                '<a class="link-primary text-truncate" style="max-width:180px" href="' + escapeHtml(url) + '" target="_blank" title="' + escapeHtml(name) + '">' + escapeHtml(name) + '</a>' +
                (size ? '<span class="text-muted small">' + size + '</span>' : '') + dl + '</span>';
        },

        /* 多人头像组：d 为数组，元素可为字符串 url 或 {url, name}
         * 最多显示 max（默认 3）个，超出折叠为 +N；name 参与 title 与无图回退首字母 */
        avatarGroup: function (d, row, cfg) {
            var list = Array.isArray(d) ? d : [];
            var max = cfg.max || 3;
            if (!list.length) return '<span class="text-muted">-</span>';
            var shown = list.slice(0, max), rest = list.length - shown.length;
            var html = '<span class="avatar-group">';
            shown.forEach(function (u) {
                var item = (typeof u === 'string') ? { url: u } : (u || {});
                var nm = item.name || '';
                var av = item.url
                    ? '<span class="avatar-group-item"><img src="' + escapeHtml(XFAdmin.tpl(item.url, row)) + '" class="rounded-circle" style="width:28px;height:28px;object-fit:cover" alt=""></span>'
                    : '<span class="avatar-group-item avatar-xs bg-primary-subtle text-primary rounded-circle d-inline-flex align-items-center justify-content-center" style="width:28px;height:28px">' + escapeHtml(String(nm || '?').charAt(0).toUpperCase()) + '</span>';
                html += av.replace('<span ', '<span title="' + escapeHtml(nm) + '" ');
            });
            if (rest > 0) {
                html += '<span class="avatar-group-item avatar-xs bg-light text-secondary rounded-circle d-inline-flex align-items-center justify-content-center">+' + rest + '</span>';
            }
            html += '</span>';
            return html;
        },

        /* 可编辑下拉单元格：cfg = {options: {v:'label'} , url: '/api/x/{id}', field: 'status'}（变更即提交） */
        select: function (d, row, cfg) {
            var html = '<select class="form-select form-select-sm xf-cell-select" style="min-width:96px"' +
                (cfg.url ? ' data-url="' + escapeHtml(XFAdmin.tpl(cfg.url, row)) + '"' : '') +
                (cfg.field ? ' data-field="' + escapeHtml(cfg.field) + '"' : '') + '>';
            var opts = cfg.options || {};
            Object.keys(opts).forEach(function (v) {
                html += '<option value="' + escapeHtml(v) + '"' + (String(d) === String(v) ? ' selected' : '') + '>' + escapeHtml(opts[v]) + '</option>';
            });
            return html + '</select>';
        },

        /* 悬浮提示（Bootstrap Tooltip）：cfg = {text: '提示模板 {field}', field, placement, icon, length} */
        tooltip: function (d, row, cfg) {
            var v = str(d);
            if (!v && !cfg.text) return '<span class="text-muted">-</span>';
            var tip = cfg.text ? tplRaw(cfg.text, row) : str(cfg.field ? row[cfg.field] : d);
            var show = cfg.length && v.length > cfg.length ? v.slice(0, cfg.length) + '…' : v;
            return '<span class="xf-tip-underline" data-bs-toggle="tooltip" data-bs-placement="' + escapeHtml(cfg.placement || 'top') + '" data-bs-title="' + escapeHtml(tip) + '">' +
                (cfg.icon ? '<i class="' + escapeHtml(XFAdmin.iconClass(cfg.icon)) + ' me-1 text-muted"></i>' : '') + escapeHtml(show) + '</span>';
        },

        /* 气泡提示（Bootstrap Popover，点击/聚焦触发）：cfg = {title, content: '模板 {field}', field, label, icon, placement, trigger, html} */
        popover: function (d, row, cfg) {
            var content = cfg.content ? tplRaw(cfg.content, row) : str(cfg.field ? row[cfg.field] : d);
            if (!content) return '<span class="text-muted">-</span>';
            var title = cfg.title ? tplRaw(cfg.title, row) : '';
            var label = cfg.label ? tplRaw(cfg.label, row) : str(d);
            return '<a tabindex="0" role="button" class="xf-pointer link-primary text-decoration-none text-nowrap" data-bs-toggle="popover"' +
                ' data-bs-trigger="' + escapeHtml(cfg.trigger || 'focus') + '" data-bs-placement="' + escapeHtml(cfg.placement || 'top') + '"' +
                (title ? ' data-bs-title="' + escapeHtml(title) + '"' : '') +
                ' data-bs-content="' + escapeHtml(content) + '"' + (cfg.html ? ' data-bs-html="true"' : '') + '>' +
                '<i class="' + escapeHtml(XFAdmin.iconClass(cfg.icon || 'ti ti-info-circle')) + ' me-1"></i>' + escapeHtml(label) + '</a>';
        },

        /* 按钮切换（点击在两种状态间切换，可选 AJAX 提交）：
         * cfg = {on:1, off:0, on_label, off_label, on_class, off_class, url({id}), field} */
        toggle: function (d, row, cfg) {
            var on = cfg.on !== undefined ? cfg.on : 1;
            var off = cfg.off !== undefined ? cfg.off : 0;
            var isOn = String(d) === String(on) || d === true;
            var onClass = safeToken(cfg.on_class || 'btn-success', 'btn-success');
            var offClass = safeToken(cfg.off_class || 'btn-outline-secondary', 'btn-outline-secondary');
            var onLabel = cfg.on_label || '启用';
            var offLabel = cfg.off_label || '停用';
            return '<button type="button" class="btn btn-sm xf-cell-toggle ' + escapeHtml(isOn ? onClass : offClass) + '"' +
                ' data-xf-state="' + (isOn ? '1' : '0') + '"' +
                ' data-xf-on="' + escapeHtml(str(on)) + '" data-xf-off="' + escapeHtml(str(off)) + '"' +
                ' data-xf-on-label="' + escapeHtml(onLabel) + '" data-xf-off-label="' + escapeHtml(offLabel) + '"' +
                ' data-xf-on-class="' + escapeHtml(onClass) + '" data-xf-off-class="' + escapeHtml(offClass) + '"' +
                (cfg.url ? ' data-xf-url="' + escapeHtml(XFAdmin.tpl(cfg.url, row)) + '"' : '') +
                ' data-xf-field="' + escapeHtml(cfg.field || 'status') + '" data-xf-id="' + escapeHtml(row && row.id != null ? row.id : '') + '">' +
                '<i class="ti ti-' + (isOn ? 'check' : 'ban') + ' me-1"></i>' + escapeHtml(isOn ? onLabel : offLabel) + '</button>';
        },

        /* 状态点：cfg.map = {value: {label, color}} 或 {value: 'color'} */
        status: function (d, row, cfg) {
            var m = (cfg.map || {})[d];
            var color = 'secondary', label = str(d);
            if (typeof m === 'string') { color = m; }
            else if (m) { color = m.color || 'secondary'; label = m.label != null ? m.label : label; }
            color = safeToken(color, 'secondary', XF_VARIANTS);
            return '<span class="d-inline-flex align-items-center gap-1 text-nowrap"><span class="xf-status-dot bg-' + color + '"></span>' + escapeHtml(label) + '</span>';
        },

        /* 涨跌趋势：正值绿升 / 负值红降。cfg = {suffix: '%', decimals: 1, invert} */
        trend: function (d, row, cfg) {
            var n = parseFloat(d);
            if (isNaN(n)) return '<span class="text-muted">-</span>';
            var up = cfg.invert ? n < 0 : n > 0;
            var cls = n === 0 ? 'text-muted' : (up ? 'text-success' : 'text-danger');
            var icon = n === 0 ? 'ti ti-minus' : (n > 0 ? 'ti ti-trending-up' : 'ti ti-trending-down');
            var txt = (n > 0 ? '+' : '') + n.toFixed(cfg.decimals == null ? 1 : cfg.decimals) + (cfg.suffix == null ? '%' : cfg.suffix);
            return '<span class="' + cls + ' text-nowrap fw-medium"><i class="' + icon + ' me-1"></i>' + escapeHtml(txt) + '</span>';
        },

        /* 迷你趋势图（内联 SVG，无第三方依赖）：值为数字数组或逗号分隔串。cfg = {type: 'line'|'bar', width, height, color} */
        sparkline: function (d, row, cfg) {
            var arr = (Array.isArray(d) ? d : str(d).split(',')).map(function (x) { return parseFloat(x); }).filter(function (x) { return isFinite(x); });
            if (arr.length < 2) return '<span class="text-muted">-</span>';
            var w = cfg.width || 90, h = cfg.height || 24;
            var max = Math.max.apply(null, arr), min = Math.min.apply(null, arr);
            var range = (max - min) || 1;
            var color = escapeHtml(cfg.color || '#3e60d5');
            if (cfg.type === 'bar') {
                var bw = w / arr.length;
                var bars = arr.map(function (v, i) {
                    var bh = Math.max(1, (v - min) / range * (h - 2));
                    return '<rect x="' + (i * bw + 1).toFixed(1) + '" y="' + (h - bh).toFixed(1) + '" width="' + Math.max(1, bw - 2).toFixed(1) + '" height="' + bh.toFixed(1) + '" rx="1" fill="' + color + '"></rect>';
                }).join('');
                return '<svg class="xf-spark" width="' + w + '" height="' + h + '" viewBox="0 0 ' + w + ' ' + h + '">' + bars + '</svg>';
            }
            var pts = arr.map(function (v, i) {
                return (i / (arr.length - 1) * (w - 2) + 1).toFixed(1) + ',' + ((1 - (v - min) / range) * (h - 4) + 2).toFixed(1);
            }).join(' ');
            var last = arr[arr.length - 1];
            var lastY = ((1 - (last - min) / range) * (h - 4) + 2).toFixed(1);
            return '<svg class="xf-spark" width="' + w + '" height="' + h + '" viewBox="0 0 ' + w + ' ' + h + '">' +
                '<polyline points="' + pts + '" fill="none" stroke="' + color + '" stroke-width="1.5"></polyline>' +
                '<circle cx="' + (w - 1) + '" cy="' + lastY + '" r="2" fill="' + color + '"></circle></svg>';
        },

        /* 单元格时间线：值为 [{time,title,text,color}] 或字符串数组。cfg = {max: 2, title}
         * 超过 max 条时显示"查看全部"按钮，点击弹出完整时间线 */
        timeline: function (d, row, cfg) {
            var list = Array.isArray(d) ? d : [];
            if (!list.length) return '<span class="text-muted">-</span>';
            var max = cfg.max || 2;
            var html = '<div class="xf-cell-tl">';
            list.slice(0, max).forEach(function (ev) {
                var t = typeof ev === 'string' ? { title: ev } : (ev || {});
                html += '<div class="xf-cell-tl-item"><span class="xf-cell-tl-dot bg-' + escapeHtml(t.color || 'primary') + '"></span>' +
                    (t.time ? '<span class="text-muted fs-12 me-1">' + escapeHtml(t.time) + '</span>' : '') +
                    '<span>' + escapeHtml(t.title || t.text || '') + '</span></div>';
            });
            if (list.length > max) {
                html += '<button type="button" class="btn btn-link btn-sm p-0 fs-12 xf-cell-tl-more" data-xf-tl="' + escapeHtml(JSON.stringify(list)) + '"' +
                    ' data-xf-tl-title="' + escapeHtml(cfg.title || '完整时间线') + '">查看全部 ' + list.length + ' 条 <i class="ti ti-chevron-right fs-12"></i></button>';
            }
            return html + '</div>';
        },

        /* 下拉按钮组（单个按钮，点击展开操作菜单）：cfg = {label, icon, class, items: [同 actions 子项]} */
        dropdown: function (d, row, cfg) {
            return XFAdmin.cellRenderers.actions(d, row, {
                items: [{
                    label: cfg.label || '操作',
                    icon: cfg.icon || 'ti ti-settings',
                    class: cfg.class || 'btn-soft-secondary',
                    dropdown: cfg.items || []
                }]
            });
        },

        /* 行操作栏：cfg.items = [{label, icon, class, url, ajax, method, confirm, reload, action, dropdown, view, fields}] */
        actions: function (d, row, cfg) {
            var html = '<div class="btn-group btn-group-sm xf-row-actions" role="group">';
            (cfg.items || []).forEach(function (item, idx) {
                // 受保护记录：依据 item.hideFlags 声明的行级标记隐藏对应操作按钮
                // （如 _xf_disable_edit / _xf_disable_delete），与后端鉴权保持一致，
                // 避免对受保护数据（如超级管理员账号 / 超管角色组）展示无权操作按钮。
                if (item.hideFlags && Array.isArray(item.hideFlags) && row) {
                    for (var hf = 0; hf < item.hideFlags.length; hf++) {
                        if (row[item.hideFlags[hf]]) {
                            return; // 命中禁用标记，跳过该动作渲染
                        }
                    }
                }
                if (item.dropdown) {
                    html += '<div class="btn-group btn-group-sm" role="group">' +
                        '<button type="button" class="btn ' + escapeHtml(item.class || 'btn-soft-secondary') + ' dropdown-toggle" data-bs-toggle="dropdown">' +
                        (item.icon ? '<i class="' + escapeHtml(item.icon) + '"></i> ' : '') + escapeHtml(item.label || '更多') + '</button><ul class="dropdown-menu">';
                    item.dropdown.forEach(function (sub, sidx) {
                        if (sub.type === 'divider') { html += '<li><hr class="dropdown-divider"></li>'; return; }
                        html += '<li>' + actionAnchor(sub, row, idx + '-' + sidx, 'dropdown-item') + '</li>';
                    });
                    html += '</ul></div>';
                    return;
                }
                html += actionAnchor(item, row, String(idx), 'btn ' + (item.class || 'btn-soft-primary'));
            });
            return html + '</div>';

            function actionAnchor(item, row, key, cls) {
                var attrs = ' class="' + escapeHtml(cls) + '"';
                var inner = (item.icon ? '<i class="' + escapeHtml(item.icon) + '"></i>' : '') +
                    (item.label && item.icon ? ' ' : '') + (item.label ? escapeHtml(item.label) : '');
                if (item.title) attrs += ' title="' + escapeHtml(item.title) + '"';
                // 动作类型归一化：兼容 action / type 两种键名（删除等动作常用 type 声明）
                var act = item.action || item.type || '';
                // 行编辑：action=edit（弹出模态表单，保存后自动刷新表格）
                if (act === 'edit') {
                    var editCfg = {
                        url: item.ajax ? XFAdmin.tpl(item.ajax, row) : '',
                        method: item.method || 'PUT',
                        title: (item.editTitle || item.title) ? tplRaw(item.editTitle || item.title, row) : '编辑',
                        fields: item.fields || null,
                        reload: item.reload !== false,
                        page: item.page ? XFAdmin.tpl(item.page, row) : '',
                        frame: !!item.frame,
                        size: item.size || '',
                        maximizable: item.maximizable !== false,
                        viewTitle: item.viewTitle || ''
                    };
                    attrs += ' data-xf-act="edit" data-xf-edit="' + escapeHtml(JSON.stringify(editCfg)) + '"';
                    return '<button type="button"' + attrs + '>' + inner + '</button>';
                }
                // 行详情：action=view（item.view 支持个性化详情布局：layout/sections/header/template/ajax 等）
                if (act === 'view' && (item.view || item.viewTitle)) {
                    attrs += ' data-xf-view="' + escapeHtml(JSON.stringify(item.view || { title: item.viewTitle })) + '"';
                }
                // 行详情（弹窗加载远程页面）：action=modal 复用声明式 data-xf-page-dialog 触发器，
                // 在模态框中加载 item.url 指向的「丰富齐全」详情页（如系统日志详情）。
                if (act === 'modal' && item.url) {
                    attrs += ' data-xf-page-dialog="' + escapeHtml(XFAdmin.tpl(item.url, row)) + '"';
                    if (item.title) attrs += ' data-xf-title="' + escapeHtml(tplRaw(item.title, row)) + '"';
                    if (item.size) attrs += ' data-xf-size="' + escapeHtml(item.size) + '"';
                    if (item.maximizable) attrs += ' data-xf-maximizable="1"';
                    return '<button type="button"' + attrs + '>' + inner + '</button>';
                }
                // 删除动作：渲染为按钮并触发确认弹窗 + 异步请求，禁止直接跳转（否则会绕过确认）
                if (act === 'delete') {
                    attrs += ' data-xf-act="delete"'
                        + ' data-xf-url="' + escapeHtml(XFAdmin.tpl(item.url || item.ajax, row)) + '"'
                        + ' data-xf-method="' + escapeHtml(item.method || 'POST') + '"';
                    if (item.confirm) attrs += ' data-xf-confirm="' + escapeHtml(item.confirm) + '"';
                    if (item.confirm_popover) attrs += ' data-xf-confirm-popover="1"';
                    if (item.reload) attrs += ' data-xf-reload="1"';
                    return '<button type="button"' + attrs + '>' + inner + '</button>';
                }
                if (item.url) {
                    var itemHref = safeLink(XFAdmin.tpl(item.url, row), '#');
                    return '<a href="' + escapeHtml(itemHref) + '"' + attrs + (item.target ? ' target="' + escapeHtml(item.target) + '"' : '') + '>' + inner + '</a>';
                }
                attrs += ' data-xf-act="' + escapeHtml(act || 'ajax') + '"';
                if (item.ajax) attrs += ' data-xf-url="' + escapeHtml(XFAdmin.tpl(item.ajax, row)) + '"';
                if (item.method) attrs += ' data-xf-method="' + escapeHtml(item.method) + '"';
                if (item.confirm) attrs += ' data-xf-confirm="' + escapeHtml(item.confirm) + '"';
                if (item.confirm_popover) attrs += ' data-xf-confirm-popover="1"';
                if (item.reload) attrs += ' data-xf-reload="1"';
                if (item.event) attrs += ' data-xf-event="' + escapeHtml(item.event) + '"';
                // 领域管理动作：op 端点提交（_op + dataset + id [+ 输入值]）
                if (item.op) {
                    attrs += ' data-xf-op="' + escapeHtml(item.op) + '"';
                    if (item.dataset) attrs += ' data-xf-dataset="' + escapeHtml(item.dataset) + '"';
                    if (item.prompt) attrs += ' data-xf-prompt="' + escapeHtml(item.prompt) + '"';
                    if (item.arg) attrs += ' data-xf-arg="' + escapeHtml(item.arg) + '"';
                }
                return '<button type="button"' + attrs + '>' + inner + '</button>';
            }
        }
    };

    /* 按钮组别名（与 actions 等价，语义化命名） */
    XFAdmin.cellRenderers.buttons = XFAdmin.cellRenderers.actions;

    /* 头像堆叠别名：avatarStack 与 avatarGroup 等价（PHP 快捷白名单用 avatarStack 命名，二者指向同一实现） */
    XFAdmin.cellRenderers.avatarStack = XFAdmin.cellRenderers.avatarGroup;

    /* 复合信息单元格：常用于「负责人 / 申请人 / 客户」等多字段信息列。
     * d 可为对象 {icon, title, sub, meta, url, color, status, badge} 或字符串（降级为 title）。
     * cfg = {showMeta, showStatus, statusMap} */
    XFAdmin.cellRenderers.rich = function (d, row, cfg) {
        cfg = cfg || {};
        // cfg.title/sub/status/avatar/url/meta 的取值：若字符串含 {field} 占位则按模板解析，
        // 否则若 row 中存在同名键则直接取该字段值，再否则当作字面量。
        function fieldOrTpl(v, r) {
            if (typeof v !== 'string') return v;
            if (v.indexOf('{') !== -1) return XFAdmin.tpl(v, r);
            return (r && r[v] !== undefined) ? r[v] : v;
        }
        // 兼容两种数据来源：
        //  1) d 已是对象 {icon,title,sub,meta,url,color,status}
        //  2) d 为字段值字符串；title/sub/status 经 cfg 从 row 取字段（支持 {field} 占位与字面量）
        var o = (typeof d === 'object' && d !== null) ? d : {};
        var titleVal = o.title !== undefined ? o.title : (cfg.title !== undefined ? fieldOrTpl(cfg.title, row) : d);
        var subVal   = o.sub   !== undefined ? o.sub   : (cfg.sub   !== undefined ? fieldOrTpl(cfg.sub, row) : '');
        var iconVal  = o.icon  !== undefined ? o.icon  : (cfg.icon  || '');
        var metaVal  = o.meta  !== undefined ? o.meta  : (cfg.meta  !== undefined ? fieldOrTpl(cfg.meta, row) : '');
        var urlVal   = o.url   !== undefined ? o.url   : (cfg.url   !== undefined ? fieldOrTpl(cfg.url, row) : '');
        var colorVal = o.color !== undefined ? o.color : (cfg.color || '');
        var statusKey = o.status !== undefined ? o.status : (cfg.status !== undefined ? fieldOrTpl(cfg.status, row) : '');
        var avatarVal = o.avatar !== undefined ? o.avatar : (cfg.avatar !== undefined ? fieldOrTpl(cfg.avatar, row) : '');
        var iconHtml = '';
        if (avatarVal) {
            iconHtml = '<img src="' + escapeHtml(avatarVal) + '" class="xf-rich-icon rounded-circle object-fit-cover" alt="" onerror="this.style.display=\'none\'">';
        } else if (iconVal) {
            iconHtml = '<span class="xf-rich-icon ' + escapeHtml(colorVal ? 'bg-' + colorVal + '-subtle text-' + colorVal : 'bg-light text-secondary') + '"><i class="' + escapeHtml(iconVal) + '"></i></span>';
        }
        if (!titleVal && !subVal && !iconHtml) return '<span class="text-muted">-</span>';
        var title = '<span class="xf-rich-title">' + escapeHtml(str(titleVal)) + '</span>';
        if (urlVal) {
            title = '<a href="' + escapeHtml(urlVal) + '" class="link-body">' + title + '</a>';
        }
        var sub = subVal ? '<span class="xf-rich-sub">' + escapeHtml(str(subVal)) + '</span>' : '';
        var meta = (cfg.showMeta && metaVal) ? '<span class="xf-rich-meta text-muted fs-12">' + escapeHtml(str(metaVal)) + '</span>' : '';
        var status = '';
        if (statusKey) {
            var sm = (cfg.statusMap || {})[statusKey];
            var sv = typeof sm === 'string' ? sm : (sm && sm.variant ? sm.variant : 'secondary');
            var sl = sm && sm.label ? sm.label : statusKey;
            status = ' <span class="badge rounded-pill badge-soft-' + escapeHtml(sv) + ' xf-rich-badge">' + escapeHtml(sl) + '</span>';
        }
        return '<div class="d-flex align-items-center gap-2 xf-rich-cell">' + iconHtml +
            '<div class="d-flex flex-column lh-sm">' + title + sub + meta + '</div>' + status + '</div>';
    };

    /* 官方插件注册入口：供外部 JS 扩展自定义单元格渲染器。
     * name 为类型字符串，fn(data, row, cfg, meta) 返回 HTML 字符串。
     * 注册后可在 DataTable 列配置中直接使用 ['type'=>name, 'cfg'=>...]。
     * 若 name 已存在则覆盖并输出 console.warn（避免静默丢失实现）。 */
    XFAdmin.registerCellRenderer = function (name, fn) {
        if (!name || typeof fn !== 'function') {
            console.error('[XfAdmin] registerCellRenderer 失败：name 与 fn 必填');
            return;
        }
        if (XFAdmin.cellRenderers[name]) {
            console.warn('[XfAdmin] 单元格渲染器 "' + name + '" 已被覆盖');
        }
        XFAdmin.cellRenderers[name] = fn;
    };

    /* 安全获取渲染器（不存在返回 null，便于调用方自行回退） */
    XFAdmin.getCellRenderer = function (name) {
        return XFAdmin.cellRenderers[name] || null;
    };

    XFAdmin.scan = function (root) {
        root = root || document;
        var nodes = root.querySelectorAll('[data-xf]');
        Array.prototype.forEach.call(nodes, function (el) {
            if (el.__xfInited) return;
            var name = el.getAttribute('data-xf');
            var fn = XFAdmin.widgets[name];
            if (!fn) return;
            try {
                var instance = fn(el, readConfig(el));
                // 仅在成功后置位：初始化失败（常见原因是插件 JS 尚未加载完）时
                // 允许后续 scan() 重试，避免组件永久静默空白
                el.__xfInited = true;
                // 记录组件名，供 XFAdmin.destroy(el) 定位销毁钩子
                XFAdmin._meta.set(el, { name: name });
                if (instance) XFAdmin.instances.set(el, instance);
            } catch (e) {
                el.__xfInited = false;
                console.error('[XfAdmin] 初始化组件失败: ' + name, el, e);
            }
        });
        // 图标统一使用 Tabler(ti) 字体图标，无需 lucide 增量渲染
        // 增量内容同样需要 Bootstrap 增强（tooltip/popover/表单校验）与远程表单托管：
        // initBootstrapExtras 内部已调用 bindRemoteForms，仅在它缺失时单独兜底
        try {
            // 单独守护：bootstrap 增强 / 远程表单托管若抛错，不应中断已完成的 [data-xf] 初始化，
            // 也不应阻断后续 DOM 区块的 scan()
            if (XFAdmin.initBootstrapExtras) XFAdmin.initBootstrapExtras(root);
            else if (XFAdmin.bindRemoteForms) XFAdmin.bindRemoteForms(root);
        } catch (e) {
            console.error('[XfAdmin] initBootstrapExtras/bindRemoteForms 执行失败:', e);
        }
    };

    /**
     * initAuthPage：认证页专属交互（分格验证码串联 + 密码强度条）。
     * 认证页是独立 HTML 文档，不在后台模板内，需自行扫描这些元素。
     */
    XFAdmin.initAuthPage = function () {
        // 分格验证码：自动跳格 / 退格 / 粘贴分发
        document.querySelectorAll('[data-xf-pin-input]').forEach(function (group) {
            if (group.__xfPin) return;
            group.__xfPin = true;
            var cells = group.querySelectorAll('[data-xf-pin-cell]');
            cells.forEach(function (cell, i) {
                cell.addEventListener('input', function () {
                    cell.value = cell.value.replace(/\D/g, '').slice(0, 1);
                    if (cell.value && i < cells.length - 1) cells[i + 1].focus();
                });
                cell.addEventListener('keydown', function (e) {
                    if (e.key === 'Backspace' && !cell.value && i > 0) cells[i - 1].focus();
                    if (e.key === 'ArrowLeft' && i > 0) cells[i - 1].focus();
                    if (e.key === 'ArrowRight' && i < cells.length - 1) cells[i + 1].focus();
                });
                cell.addEventListener('paste', function (e) {
                    var txt = (e.clipboardData || window.clipboardData).getData('text').replace(/\D/g, '').slice(0, cells.length);
                    if (!txt) return;
                    e.preventDefault();
                    for (var k = 0; k < cells.length; k++) cells[k].value = txt[k] || '';
                    (cells[txt.length] || cells[cells.length - 1]).focus();
                });
            });
        });

        // 密码强度条（[data-password="bar"] 内的 input 与相邻 .password-bar）
        document.querySelectorAll('[data-password="bar"]').forEach(function (wrap) {
            if (wrap.__xfPwd) return;
            wrap.__xfPwd = true;
            var input = wrap.querySelector('input[type="password"], input[type="text"]');
            var bar = wrap.querySelector('.password-bar');
            if (!input || !bar) return;
            var score = function (v) {
                var s = 0;
                if (v.length >= 8) s++;
                if (/[a-z]/.test(v) && /[A-Z]/.test(v)) s++;
                if (/\d/.test(v)) s++;
                if (/[^a-zA-Z0-9]/.test(v)) s++;
                return s; // 0-4
            };
            input.addEventListener('input', function () {
                bar.classList.remove('is-weak', 'is-medium', 'is-strong');
                var s = score(input.value);
                if (input.value === '') return;
                if (s <= 1) bar.classList.add('is-weak');
                else if (s <= 3) bar.classList.add('is-medium');
                else bar.classList.add('is-strong');
            });
        });
    };
    // 认证页独立文档在 DOM 就绪后自行初始化（普通后台页也会调用但无副作用）
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () { XFAdmin.initAuthPage(); });
    } else {
        XFAdmin.initAuthPage();
    }

    /** 获取元素上的插件实例 */
    XFAdmin.get = function (el) {
        if (typeof el === 'string') el = safeQuery(el);
        return el ? XFAdmin.instances.get(el) : undefined;
    };

    /* ------------------------------------------------------------------
     * 内置组件初始化器
     * ---------------------------------------------------------------- */

    // ---------- DataTable 列显隐下拉（colvis 模块未随包发布，自行实现） ----------
    function xfColvisToggle(dt, btn) {
        var existing = document.getElementById('xf-colvis-menu');
        if (existing) {
            if (existing._xfClose) document.removeEventListener('click', existing._xfClose);
            existing.remove();
            return;
        }
        var menu = document.createElement('div');
        menu.id = 'xf-colvis-menu';
        menu.className = 'dropdown-menu show p-2 shadow';
        menu.style.position = 'absolute';
        menu.style.zIndex = 2100;
        var r = btn.getBoundingClientRect();
        menu.style.top = (window.pageYOffset + r.bottom + 4) + 'px';
        menu.style.left = (window.pageXOffset + r.left) + 'px';
        menu.style.minWidth = '200px';
        dt.columns().every(function (i) {
            var col = this;
            var header = col.header();
            var title = (header ? header.textContent.trim() : '') || ('列 ' + (i + 1));
            if (!title) return;
            var wrap = document.createElement('div');
            wrap.className = 'form-check mb-1';
            var cb = document.createElement('input');
            cb.type = 'checkbox'; cb.className = 'form-check-input me-1'; cb.checked = col.visible();
            cb.id = 'xf-colvis-' + i;
            cb.addEventListener('change', function () { col.visible(cb.checked); });
            var lab = document.createElement('label');
            lab.className = 'form-check-label small'; lab.htmlFor = cb.id; lab.textContent = title;
            wrap.appendChild(cb); wrap.appendChild(lab);
            menu.appendChild(wrap);
        });
        document.body.appendChild(menu);
        setTimeout(function () {
            var onDoc = function (ev) {
                if (menu && !menu.contains(ev.target) && ev.target !== btn) {
                    document.removeEventListener('click', onDoc);
                    menu.remove();
                }
            };
            menu._xfClose = onDoc;
            document.addEventListener('click', onDoc);
        }, 0);
    }

    // ---------- 列表工具条（DataTableToolbar 组件的四个交互控件） ----------
    /** 定位工具条关联的表格节点：优先 data-xf-table 指定的 id，其次同容器内最近的表格 */
    function dtToolbarTable(el) {
        var id = el.getAttribute('data-xf-table');
        if (id) {
            var n = document.getElementById(id);
            if (n) return n.tagName === 'TABLE' ? n : (n.querySelector('table') || n);
        }
        var bar = el.closest('.xf-dt-toolbar') || el.parentNode;
        var scope = (bar && bar.parentNode) ? bar.parentNode : document;
        var t = scope.querySelector('table.dataTable');
        if (t) return t;
        // 退化：表单/卡片内第一个带 id 的表格
        return scope.querySelector('table');
    }

    /** 取 DataTables API 实例（兼容 jQuery 插件形态与 DataTables 2 原生构造） */
    function dtToolbarApi(el) {
        var node = dtToolbarTable(el);
        if (!node) return null;
        try {
            if (global.jQuery && global.jQuery.fn && global.jQuery.fn.DataTable) {
                return global.jQuery(node).DataTable();
            }
            if (typeof global.DataTable === 'function') {
                return new global.DataTable(node);
            }
        } catch (e) { /* 表格尚未初始化或重复初始化，交由调用方忽略 */ }
        return null;
    }

    /* 关键字搜索：输入防抖后调用 api.search() */
    XFAdmin.register('dt-search', function (el) {
        var timer = null;
        el.addEventListener('input', function () {
            clearTimeout(timer);
            timer = setTimeout(function () {
                var api = dtToolbarApi(el);
                if (!api) return;
                api.search(el.value || '').draw();
            }, 300);
        });
        el.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') { e.preventDefault(); el.dispatchEvent(new Event('input')); }
        });
    });

    /* 列筛选：data-field 指定列（索引或列名），为空时仅派发事件交由业务处理 */
    XFAdmin.register('dt-filter', function (el) {
        el.addEventListener('change', function () {
            var api = dtToolbarApi(el);
            var field = el.getAttribute('data-field');
            var val = el.value || '';
            if (api && field !== null && field !== '') {
                var col = /^\d+$/.test(field) ? parseInt(field, 10) : field + ':name';
                try {
                    api.column(col).search(val).draw();
                } catch (e) {
                    console.warn('[XfAdmin] dt-filter 列定位失败: ' + field, e);
                    api.search(val).draw();
                }
            }
            el.dispatchEvent(new CustomEvent('xf.dtfilter.change', {
                detail: { value: val, field: field, api: api }, bubbles: true
            }));
        });
    });

    /* 每页条数：api.page.len() */
    XFAdmin.register('dt-pagesize', function (el) {
        el.addEventListener('change', function () {
            var n = parseInt(el.value, 10);
            if (!n || n < 1) return;
            var api = dtToolbarApi(el);
            if (api) api.page.len(n).draw();
        });
    });

    /* 视图切换：同步 active 态并派发 xf.dtview.change */
    XFAdmin.register('dt-views', function (el) {
        el.addEventListener('click', function (e) {
            var btn = e.target.closest('button[data-view]');
            if (!btn || !el.contains(btn)) return;
            Array.prototype.forEach.call(el.querySelectorAll('button[data-view]'), function (b) {
                b.classList.toggle('active', b === btn);
            });
            el.dispatchEvent(new CustomEvent('xf.dtview.change', {
                detail: { view: btn.getAttribute('data-view'), button: btn, api: dtToolbarApi(el) }, bubbles: true
            }));
        });
    });

    // ---------- DataTable（含模板列 / 徽章列 / 富渲染器 / 列筛选） ----------
    XFAdmin.register('datatable', function (el, config) {
        if (!global.DataTable) return;
        var dt = config.dt || {};

        // 注册缺失的 colvis 按钮类型（其扩展模块未随包发布），避免
        // “Cannot extend unknown button type: colvis” 导致整个初始化抛出并中断
        var XF_DT = global.DataTable;
        if (XF_DT.ext && XF_DT.ext.buttons && !XF_DT.ext.buttons.colvis) {
            XF_DT.ext.buttons.colvis = {
                text: '<i class="ti ti-columns"></i> 列显示',
                className: 'btn btn-sm btn-secondary buttons-colvis',
                action: function (e, api, node) {
                    if (e && e.preventDefault) e.preventDefault();
                    if (e && e.stopPropagation) e.stopPropagation();
                    var btnEl = node && node.get ? node.get(0) : node;
                    xfColvisToggle(api, btnEl);
                }
            };
        }
        // 注册 xfButton 基础类型，供 refresh / fullscreen 包内扩展按钮使用，
        // 避免 “Cannot extend unknown button type: xfButton”
        if (XF_DT.ext && XF_DT.ext.buttons && !XF_DT.ext.buttons.xfButton) {
            XF_DT.ext.buttons.xfButton = {
                text: '',
                action: function () {}
            };
        }
        // print / printHtml5 互为别名（历史配置里写过 printHtml5，但打印扩展注册的类型名是 print），
        // 并在打印扩展缺失时兜底为 window.print，避免 “Cannot extend unknown button type” 中断初始化
        if (XF_DT.ext && XF_DT.ext.buttons) {
            var B = XF_DT.ext.buttons;
            if (!B.print) {
                B.print = B.printHtml5 || {
                    text: '<i class="ti ti-printer"></i> 打印',
                    className: 'btn btn-sm btn-secondary buttons-print',
                    action: function () { window.print(); }
                };
            }
            if (!B.printHtml5) B.printHtml5 = B.print;
        }

        // 缺省中文语言包（配置传入的 language 优先）
        dt.language = Object.assign({}, XFAdmin.dtLanguage, dt.language || {});

        // 列元信息（label + 渲染函数），供行详情弹窗（viewRow）复用列渲染与中文列名
        var colMeta = {};
        (dt.columns || []).forEach(function (col) {
            if (col.xfTemplate) {
                var tpl = col.xfTemplate;
                col.render = function (data, type, row) {
                    if (type && type !== 'display') return data;
                    return XFAdmin.tpl(tpl, row);
                };
                if (col.orderable === undefined) col.orderable = false;
                delete col.xfTemplate;
            }
            if (col.xfBadges) {
                var badges = col.xfBadges;
                col.render = function (data, type) {
                    if (type && type !== 'display') return data;
                    var variant = badges[data];
                    var safe = escapeHtml(data);
                    return variant ? '<span class="badge bg-' + variant + '-subtle text-' + variant + '">' + safe + '</span>' : safe;
                };
                delete col.xfBadges;
                if (typeof col.data === 'string' && col.data) colMeta[col.data] = { render: col.render };
            }
            if (col.xfRender) {
                var cfg = col.xfRender;
                // 渲染器解析优先级：内置/已注册渲染器 -> 'js:函数名' 开发者自定义全局函数 -> 纯文本兜底。
                // 'js:' 函数签名与渲染器一致：fn(data, row, cfg, meta) => HTML 字符串；支持点号路径（如 js:App.render.money）
                var renderer = XFAdmin.cellRenderers[cfg.type];
                if (!renderer && typeof cfg.type === 'string' && cfg.type.indexOf('js:') === 0) {
                    var fnPath = cfg.type.slice(3);
                    renderer = function (data, row, c, meta) {
                        var fn = fnPath.split('.').reduce(function (o, k) { return o ? o[k] : null; }, global);
                        if (typeof fn === 'function') {
                            try { return fn(data, row, c, meta); } catch (err) { /* 自定义渲染异常回退文本 */ }
                        }
                        return XFAdmin.cellRenderers.text(data, row, c, meta);
                    };
                }
                renderer = renderer || XFAdmin.cellRenderers.text;
                var cellEvent = cfg.event || null; // 单元格事件：'click' 或 {click:'handler', dblclick:'handler'}
                col.render = function (data, type, row, meta) {
                    if (type && type !== 'display') return cfg.type === 'actions' ? '' : data;
                    var html = renderer(data, row || {}, cfg, meta);
                    // 单元格事件系统：渲染结果包裹可点击/双击的透明事件锚，
                    // 点击时 dispatch xf:cell-event 自定义事件，开发者用 XFAdmin.onCell(name, fn) 订阅。
                    if (cellEvent && html) {
                        var evs = (typeof cellEvent === 'string') ? { click: cellEvent } : cellEvent;
                        var evAttr = ' data-xf-cell-event="' + escapeHtml(JSON.stringify(evs)) + '"';
                        return '<span class="xf-cell-event" tabindex="0"' + evAttr +
                            ' data-xf-cell-row="' + escapeHtml(JSON.stringify(row || {})) + '">' + html + '</span>';
                    }
                    return html;
                };
                delete col.xfRender;
                // 交互/操作类渲染器不适合在详情弹窗中静态展示，不纳入详情复用
                var interactive = { actions: 1, buttons: 1, dropdown: 1, input: 1, select: 1, 'switch': 1, toggle: 1, timeline: 1 };
                if (typeof col.data === 'string' && col.data && !interactive[cfg.type]) {
                    colMeta[col.data] = { render: col.render };
                }
            }
        });

        // 包内扩展按钮（refresh / fullscreen / density）
        (dt.buttons || []).forEach(function (btn, i) {
            if (!btn || !btn.xfButton) return;
            var kind = btn.xfButton;
            delete btn.xfButton;
            if (kind === 'refresh') {
                btn.text = '<i class="ti ti-refresh"></i> 刷新';
                btn.action = function (e, api) { api.ajax && api.ajax.url() ? api.ajax.reload(null, false) : api.draw(false); };
            } else if (kind === 'fullscreen') {
                btn.text = '<i class="ti ti-maximize"></i> 全屏';
                btn.action = function () {
                    var card = el.closest('.card') || el.closest('.table-responsive') || el.parentElement;
                    if (!document.fullscreenElement) { card.requestFullscreen && card.requestFullscreen(); }
                    else { document.exitFullscreen && document.exitFullscreen(); }
                };
            } else if (kind === 'density') {
                var isCompact = el.classList.contains('xf-dt-compact');
                btn.text = isCompact
                    ? '<i class="ti ti-rows-2"></i> 宽松'
                    : '<i class="ti ti-rows-3"></i> 紧凑';
                btn.action = function () {
                    var compact = el.classList.toggle('xf-dt-compact');
                    var btnEl = el.closest('.card') ? el.closest('.card').querySelector('.xf-btn-density') : null;
                    if (btnEl) {
                        btnEl.innerHTML = compact
                            ? '<i class="ti ti-rows-2"></i> 宽松'
                            : '<i class="ti ti-rows-3"></i> 紧凑';
                    }
                };
            }
        });

        // serverSide 模式：压缩协议参数 + 排序「字段名化」。
        //
        // 原生协议有两个实质缺陷：
        //  1. `order[i][column]` 传的是列「索引」而非字段名。列被隐藏 / 列顺序变化 /
        //     stateSave 恢复时索引错位，会把数据排到错误的列上；
        //  2. 多列表格的 columns+order+search 数组可超 3KB，触发 WAF 或 414。
        //
        // 现统一为：
        //  · sort=字段名,字段名  +  order=asc,desc     （FastAdmin 风格，多列逗号分隔）
        //  · 取消排序时不携带任何排序参数（服务端按默认顺序返回）
        //  · columns/search 仍压缩为 xfc/xfs（由 DataSet::parseRequest 还原）
        //  · 调用方自定义的 ajax.data 先执行，其返回值可覆盖默认参数
        if (dt.serverSide && dt.ajax) {
            var ajaxCfg = (typeof dt.ajax === 'string') ? { url: dt.ajax } : dt.ajax;
            var userData = ajaxCfg.data;
            ajaxCfg.data = function (d) {
                d = d || {};
                if (typeof userData === 'function') {
                    var replaced = userData(d);
                    if (replaced && typeof replaced === 'object') d = replaced;
                } else if (userData && typeof userData === 'object') {
                    Object.keys(userData).forEach(function (k) { d[k] = userData[k]; });
                }

                var enc = encodeURIComponent;
                var colDefs = (d.columns && d.columns.length) ? d.columns : (dt.columns || []);

                // 列索引 → 字段名（辅助列 data 为 null，不参与排序）
                var fieldOf = function (index) {
                    var col = colDefs[index];
                    if (!col) return null;
                    var src = col.data;
                    if (src !== null && typeof src === 'object') src = src._ || src.sort || null;
                    if (src === null || src === undefined || src === '') return null;
                    return String(src);
                };

                // 排序：字段名 + 方向（支持多列；空数组 = 取消排序）
                if (Array.isArray(d.order)) {
                    var sortFields = [];
                    var sortDirs = [];
                    d.order.forEach(function (item) {
                        if (!item) return;
                        var index = parseInt(item.column, 10);
                        if (isNaN(index)) return;
                        var field = fieldOf(index);
                        if (!field) return;
                        sortFields.push(field);
                        sortDirs.push(String(item.dir).toLowerCase() === 'desc' ? 'desc' : 'asc');
                    });
                    if (sortFields.length) {
                        d.sort = sortFields.join(',');
                        d.order = sortDirs.join(',');
                        // 兼容压缩协议：字段名:方向（d=desc / a=asc），
                        // 服务端 DataSet::expandCompact 既能解析字段名也能解析旧列索引，两条通道并存。
                        d.xfo = sortFields.map(function (field, i) {
                            return enc(field) + ':' + (sortDirs[i] === 'desc' ? 'd' : 'a');
                        }).join('|');
                    } else {
                        delete d.order;
                        delete d.xfo;
                    }
                }

                if (Array.isArray(d.columns)) {
                    d.xfc = d.columns.map(function (c) {
                        return enc(c.data == null ? '' : c.data) + ':' + (c.searchable ? 1 : 0) + ':' + (c.orderable ? 1 : 0) +
                            (c.search && c.search.value ? ':' + enc(c.search.value) : '');
                    }).join('|');
                    delete d.columns;
                }
                if (d.search && typeof d.search === 'object') {
                    if (d.search.value) d.xfs = d.search.value;
                    delete d.search;
                }
                return d;
            };
            var ajaxMethod = String(ajaxCfg.type || ajaxCfg.method || 'GET').toUpperCase();
            if (ajaxMethod === 'POST') {
                ajaxCfg.type = 'POST';
                var csrfTk = XFAdmin.csrf();
                if (csrfTk) ajaxCfg.headers = Object.assign({ 'X-CSRF-TOKEN': csrfTk }, ajaxCfg.headers || {});
            }
            dt.ajax = ajaxCfg;
        }

        // AJAX 错误优雅提示（阻止 DataTables 原生 alert 弹窗，参照 TableTools 错误处理）
        try { global.DataTable.ext.errMode = 'none'; } catch (e) { /* noop */ }
        var dtContainer = el.closest('.dt-container');
        el.addEventListener('error.dt', function () {
            // 设置 .dt-empty 为错误信息（模式）
            var tmp = dtContainer ? dtContainer.querySelector('.dt-empty') : null;
            if (tmp) tmp.innerHTML = '<div class="text-danger"><i class="ti ti-alert-circle"></i> 数据加载失败，请稍后重试</div>';
            // 隐藏 processing 遮罩
            var processing = dtContainer ? dtContainer.querySelector('.dt-processing') : null;
            if (processing) processing.style.display = 'none';
            XFAdmin.toast({ body: '表格数据加载失败，请检查网络或稍后重试', variant: 'danger' });
        });
        if (global.jQuery) {
            global.jQuery(el).on('error.dt', function (e, settings, techNote, message) {
                console.warn('[XfAdmin] DataTables:', message);
            });
        }

        // 智能 dataSrc：兼容多种服务端返回格式（参照 TableTools）
        // 支持格式：{data:[...], recordsTotal:...} | {list:[...], total:...} | {rows:[...], count:...} | 纯数组
        if (dt.ajax && !(typeof dt.ajax === 'object' && dt.ajax.dataSrc)) {
            var srcAjax = typeof dt.ajax === 'string' ? { url: dt.ajax } : (dt.ajax || {});
            var origDataSrc = srcAjax.dataSrc;
            if (!origDataSrc || origDataSrc === 'data') {
                srcAjax.dataSrc = function (res) {
                    if (Array.isArray(res)) return res;
                    if (res && res.data) return res.data;
                    if (res && res.list)    return res.list;
                    if (res && res.rows)    return res.rows;
                    return res || [];
                };
            }
            // 同时处理 recordsFiltered/recordsTotal 在不同格式下的键名
            var origDataFiltered = srcAjax.dataFiltered;
            var origDataTotal = srcAjax.dataTotal;
            // 这些字段 DataTables 会自动从返回对象读取同名属性，
            // 但如果服务端用其他键名（如 total/count），需要在 dataSrc 中注入。
            // 此处保留兼容层：支持返回对象含 recordsTotal/dataTotal/total 任一种。
            dt.ajax = srcAjax;
        }

        // processing 遮罩层显示/隐藏（参照）：xhr 请求期间展示加载状态
        if (dt.processing !== false) {
            var _procContainer = dtContainer;
            if (global.jQuery) {
                global.jQuery(el).on('preXhr.dt', function () {
                    var proc = _procContainer ? _procContainer.querySelector('.dt-processing') : null;
                    if (proc) proc.style.display = '';
                });
                global.jQuery(el).on('xhr.dt', function () {
                    var proc = _procContainer ? _procContainer.querySelector('.dt-processing') : null;
                    if (proc) proc.style.display = 'none';
                });
            }
        }

        // 行分组（仅本地/非服务端数据生效）：每次绘制时按指定字段插入分组标题行
        if (config.rowGroup && dt.serverSide !== true) {
            var rgField = config.rowGroup.data;
            var rgEmpty = config.rowGroup.empty != null ? config.rowGroup.empty : '（未分组）';
            dt.drawCallback = function () {
                var api = this.api();
                var tbodyEl = api.table().node().querySelector('tbody');
                if (tbodyEl) {
                    // 先清除上一轮插入的分组行，避免叠加
                    var olds = tbodyEl.querySelectorAll('tr.xf-dt-group-row');
                    for (var oi = 0; oi < olds.length; oi++) { olds[oi].remove(); }
                }
                var rows = api.rows({ page: 'current' }).nodes();
                var data = api.rows({ page: 'current' }).data();
                // colspan 取可见列数（列显隐切换后仍能整行铺满）
                var colN = api.columns(':visible').header().length || api.columns().header().length;
                var last = undefined;
                for (var gi = 0; gi < data.length; gi++) {
                    var cur = data[gi] ? data[gi][rgField] : undefined;
                    var key = (cur == null || cur === '') ? rgEmpty : cur;
                    if (last === undefined || last !== key) {
                        // 原生实现优先：DataTables 2 可脱离 jQuery 运行，此前无守卫时每次绘制都抛 TypeError
                        var grpRow = '<tr class="xf-dt-group-row"><td colspan="' + colN + '">' +
                            '<span class="xf-dt-group-label">' + escapeHtml(String(key)) + '</span></td></tr>';
                        var rowNode = rows[gi];
                        if (rowNode && rowNode.insertAdjacentHTML) {
                            rowNode.insertAdjacentHTML('beforebegin', grpRow);
                        } else if (global.jQuery) {
                            global.jQuery(rows).eq(gi).before(grpRow);
                        }
                        last = key;
                    }
                }
            };
        }

        // createdRow 回调（参照 TableTools.createdRow）
        if (dt.createdRow) {
            var _origCreatedRow = dt.createdRow;
            dt.createdRow = function (row, data, dataIndex) {
                _origCreatedRow.call(this, row, data, dataIndex);
                // 调用 config 中指定的全局 createdRow 回调
                if (config.createdRow && typeof global[config.createdRow] === 'function') {
                    try { global[config.createdRow](row, data, dataIndex); } catch (e) { console.warn('[XfAdmin] createdRow error:', e); }
                }
            };
        } else if (config.createdRow && typeof global[config.createdRow] === 'function') {
            dt.createdRow = function (row, data, dataIndex) {
                try { global[config.createdRow](row, data, dataIndex); } catch (e) { console.warn('[XfAdmin] createdRow error:', e); }
            };
        }

        // drawCallback 包装：rowGroup 用 drawCallback，同时支持用户自定义回调（参照 TableTools.drawCallback）
        var _hasRowGroupDraw = !!dt.drawCallback;
        var _userDrawCallback = config.drawCallback && typeof global[config.drawCallback] === 'function' ? global[config.drawCallback] : null;
        if (_userDrawCallback && _hasRowGroupDraw) {
            var _origDraw = dt.drawCallback;
            dt.drawCallback = function (settings) {
                _origDraw.call(this, settings);
                try { _userDrawCallback.call(this, settings); } catch (e) { console.warn('[XfAdmin] drawCallback error:', e); }
            };
        } else if (_userDrawCallback && !_hasRowGroupDraw) {
            dt.drawCallback = function (settings) {
                try { _userDrawCallback.call(this, settings); } catch (e) { console.warn('[XfAdmin] drawCallback error:', e); }
            };
        }

        // 提前检测 show_detail 列（DT 初始化后 columns 配置可能被改写）
        var _showDetailCols = [];
        try {
            var _cols = dt.columns || [];
            for (var _di = 0; _di < _cols.length; _di++) {
                if (_cols[_di] && _cols[_di].showDetail) _showDetailCols.push(_di);
            }
        } catch (e) { /* noop */ }

        // 统一搜索 / 过滤面板（PHP 端 renderSearchPanel 渲染）
        // ---------------------------------------------------------------
        // 一个表格只有一个 `.xf-dt-search-panel`，内部可能同时包含
        // 「搜索字段」(data-xf-search) 与「过滤控件」(data-filter)。
        // 历史实现里 filterBar 与 customSearch 各自绑定一组监听器，
        // 同一表单被两个 submit 监听各提交一次 → 一次点击发两次请求。
        // 这里收敛为唯一一套采集/提交逻辑（XFAdmin.bindSearchPanel）。
        var _searchPanel = document.querySelector('.xf-dt-search-panel[data-xf-search-for="#' + el.id + '"]');

        var table;
        try {
            table = new global.DataTable(el, dt);
            el.__xfTable = table;
        } catch (err) {
            console.error('[XfAdmin] 初始化表格失败:', err);
            XFAdmin.toast({ body: '表格初始化失败：' + (err && err.message ? err.message : err), variant: 'danger' });
            return null;
        }

        // 排序增强：三态循环（升序 → 降序 → 取消）+ Shift 点击多列排序。
        // DataTables 原生只有「升序 ↔ 降序」两态且不支持取消，shift 多列也缺少视觉提示；
        // 这里统一接管表头点击，使排序行为与 FastAdmin 一致并始终按字段名提交参数。
        if (dt.ordering !== false) {
            XFAdmin.bindColumnSorting(table, el);
        }

        // row_url：整行点击跳转（config.rowUrl 存在时生效）。
        // URL 支持 {field} 占位符（按行数据替换并 encodeURIComponent，如 '/order/detail/{id}'）；
        // 点击行内链接 / 按钮 / 表单控件 / 单元格事件锚点时不拦截，避免与行内交互冲突。
        if (config.rowUrl) {
            var _xfRowUrl = String(config.rowUrl);
            el.addEventListener('click', function (ev) {
                var tr = ev.target && ev.target.closest ? ev.target.closest('tbody tr') : null;
                if (!tr || !el.contains(tr)) return;
                if (ev.target.closest('a,button,input,select,textarea,label,.dropdown-menu,[data-xf-cell-event]')) return;
                var rowData = null;
                try { rowData = table.row(tr).data(); } catch (e) { return; }
                if (!rowData || typeof rowData !== 'object') return;
                var url = _xfRowUrl.replace(/\{(\w+)\}/g, function (_m, key) {
                    var v = rowData[key];
                    return v === undefined || v === null ? '' : encodeURIComponent(String(v));
                });
                if (url) global.location.href = url;
            });
        }

        // 补充列头中文名到列元信息，并挂到表格元素供 viewRow 使用
        try {
            table.columns().every(function () {
                var src = this.dataSrc();
                if (typeof src === 'string' && src) {
                    colMeta[src] = colMeta[src] || {};
                    if (!colMeta[src].label) {
                        var hEl = this.header();
                        colMeta[src].label = hEl ? hEl.textContent.trim() : src;
                    }
                }
            });
        } catch (metaErr) { /* noop */ }
        el.__xfColMeta = colMeta;

        // show_detail：dt-control 子行展开（参照 TableTools show_detail 两种模式）
        // 模式1：callback——列配置 showDetail 为函数，调用回调生成 HTML
        // 模式2：auto——showDetail 为 true/字符串，自动渲染所有列或指定字段
        if (_showDetailCols.length > 0 && global.jQuery) {
            global.jQuery(el).on('click', 'td.dt-control', function () {
                var tr = global.jQuery(this).closest('tr');
                var row = table.row(tr);
                if (!row.child.isShown()) {
                    var rowData = row.data();
                    var colIdx = table.cell(this).index().column;
                    var colSettings = table.settings().init().columns[colIdx] || {};
                    var html = '';
                    // 模式1：回调函数（参照：row.context[0].aoColumns[col].show_detail(data, idx, row, table)）
                    if (typeof colSettings.showDetail === 'function') {
                        try {
                            var cbHtml = colSettings.showDetail(rowData, row.index(), row, table);
                            html = '<div class="table-row-detail">' + (cbHtml || '') + '</div>';
                        } catch (cbErr) {
                            html = '<div class="table-row-detail text-danger">详情渲染失败</div>';
                        }
                    } else if (typeof colSettings.showDetail === 'string' && colSettings.showDetail) {
                        // 模式2a：特定字段名，只展示该字段
                        var fieldVal = rowData ? rowData[colSettings.showDetail] : null;
                        if (fieldVal !== undefined && fieldVal !== null) {
                            if (typeof fieldVal === 'object') fieldVal = JSON.stringify(fieldVal);
                            html = '<div class="table-row-detail">' + escapeHtml(String(fieldVal)) + '</div>';
                        } else {
                            html = '<div class="table-row-detail">无详情</div>';
                        }
                    } else {
                        // 模式2b：自动渲染所有可见列键值对
                        html = '<div class="table-row-detail"><dl>';
                        if (rowData && el.__xfColMeta) {
                            Object.keys(el.__xfColMeta).forEach(function (key) {
                                var meta = el.__xfColMeta[key];
                                var label = (meta && meta.label) ? meta.label : key;
                                var val = (rowData[key] !== undefined && rowData[key] !== null) ? rowData[key] : '-';
                                if (typeof val === 'object') val = JSON.stringify(val);
                                html += '<dt>' + escapeHtml(String(label)) + '</dt><dd>' + escapeHtml(String(val)) + '</dd>';
                            });
                        }
                        html += '</dl></div>';
                    }
                    row.child(html).show();
                    tr.addClass('dt-hasChild');
                } else {
                    row.child.hide();
                    tr.removeClass('dt-hasChild');
                }
            });
        }

        // 单元格 Tooltip / Popover 渲染器需要在每次绘制后初始化 Bootstrap 实例
        var initTips = function () {
            if (!global.bootstrap) return;
            if (global.bootstrap.Tooltip) {
                el.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(function (n) {
                    global.bootstrap.Tooltip.getOrCreateInstance(n);
                });
            }
            if (global.bootstrap.Popover) {
                el.querySelectorAll('[data-bs-toggle="popover"]').forEach(function (n) {
                    global.bootstrap.Popover.getOrCreateInstance(n);
                });
            }
        };
        if (global.jQuery) global.jQuery(el).on('draw.dt', function () { setTimeout(initTips, 0); });
        setTimeout(initTips, 0);

        // === DataTables 2.x scrollX 列宽同步修复（参照 项目 TableTools） ===
        // 核心：DataTables 2.x scrollX 创建独立表头(.dt-scroll-head)和表体(.dt-scroll-body)容器。
        // 两独立 table 的列宽对齐依赖三个层面协同：
        //   - CSS: 覆盖 INSPINIA display:none!important（保布局流）+ table-layout:fixed（统一计算模式）
        //   - JS: ResizeObserver + columns.adjust() 在容器/尺寸变化时重算列宽
        //   - Event: 初始化/draw/Tab切换/窗口resize 四个时机触发同步
        // 注意：必须用 table.on() 事件（DataTable 已创建，不能用 dt.initComplete 重绑定）

        // 1) 初始化后同步列宽（requestAnimationFrame 确保布局计算完成后再 adjust）
        requestAnimationFrame(function () {
            requestAnimationFrame(function () {
                try { table.columns.adjust(); } catch (e) { /* noop */ }
            });
        });

        // 2) draw.dt 事件：每次重绘后同步
        if (global.jQuery) {
            global.jQuery(el).on('draw.dt', function () {
                setTimeout(function () {
                    try { table.columns.adjust(); } catch (e) { /* noop */ }
                }, 50);
            });
        }

        // destroy.dt 清理无条件注册（含不支持 ResizeObserver 的浏览器）：
        // 此前 sticky 清理被写在 RO 的 setTimeout 内，RO 缺失时整段不执行，jQuery
        // draw/resize 监听永久泄漏。{once:true} + 实例标记避免同一 el 重复初始化时
        // 累积多个监听。
        if (!el.__xfDtDestroyBound) {
            el.__xfDtDestroyBound = true;
            el.addEventListener('destroy.dt', function () {
                try {
                    var container = el.closest('.dt-container');
                    if (container && XFAdmin._dtResizeObserver) XFAdmin._dtResizeObserver.unobserve(container);
                } catch (e) { /* noop */ }
                // sticky 清理必须无条件执行，不能依赖 RO 分支
                if (XFAdmin.destroyTableSticky) XFAdmin.destroyTableSticky(el);
                el.__xfDtDestroyBound = false;
            }, { once: true });
        }

        // 3) ResizeObserver：每个 DT 容器独立监听，维度变化时同步（200ms 防抖）
        //    多个表格共享一个 Observer 实例（性能最优）；每个表格的 .dt-container 都注册
        if ('ResizeObserver' in window) {
            if (!XFAdmin._dtResizeObserver) {
                XFAdmin._dtResizeTimer = null;
                XFAdmin._dtResizeObserver = new ResizeObserver(function () {
                    clearTimeout(XFAdmin._dtResizeTimer);
                    XFAdmin._dtResizeTimer = setTimeout(function () {
                        try {
                            DataTable.tables({ visible: true, api: true }).columns.adjust();
                        } catch (e) { /* noop */ }
                    }, 200);
                });
            }
            // DT 初始化后 .dt-container 已存在，延迟注册确保 wrapper DOM 就绪
            setTimeout(function () {
                var container = el.closest('.dt-container');
                if (!container) return;
                XFAdmin._dtResizeObserver.observe(container);
            }, 50);
        }

        // 4) Bootstrap Tab 切换时同步所有可见表（模式）
        if (!XFAdmin._dtTabBound) {
            XFAdmin._dtTabBound = true;
            document.addEventListener('shown.bs.tab', function () {
                // 双重 RAF 确保 Tab 容器完成布局后再 adjust
                requestAnimationFrame(function () {
                    requestAnimationFrame(function () {
                        try {
                            DataTable.tables({ visible: true, api: true }).columns.adjust();
                        } catch (e) { /* noop */ }
                    });
                });
            });
        }

        // 5) window resize 兜底：窗口大小变化时同步所有可见表（300ms 防抖）
        if (!XFAdmin._dtWinResizeBound) {
            XFAdmin._dtWinResizeBound = true;
            var winResizeTimer = null;
            window.addEventListener('resize', function () {
                clearTimeout(winResizeTimer);
                winResizeTimer = setTimeout(function () {
                    try {
                        DataTable.tables({ visible: true, api: true }).columns.adjust();
                    } catch (e) { /* noop */ }
                }, 300);
            });
        }

        // 每列筛选输入条（columnFilters）
        //
        // 【为什么不做成表头下方的行】
        // DataTables 2 在 scrollX 模式下会把 <thead> 克隆到 .dt-scroll-head（可见）
        // 以及 sizing 区（测量列宽），并在每次重绘时重建这份克隆。任何往 thead 里
        // 追加的行都会被同步复制，出现「表头下两行重复筛选框」；若改注入原表 thead，
        // 又会被重绘流程丢弃（筛选行直接消失）。两条路都在和框架内部实现搏斗。
        //
        // 【本实现】直接在表格容器上方渲染一条独立的列筛选条：一次创建、不参与表头
        // 克隆流程，因此既不会重复也不会消失，代码也最简单直观、便于初学者照抄。
        if (config.columnFilters) {
            var cfScope = el.closest('.dt-container') || el.parentElement;
            // 列标题从真实表头读取（服务端下发的 columns 配置只有 data，标题在 thead 里；
            // scrollX 模式下取可见的克隆表头）
            var cfHeadRow = cfScope
                ? (cfScope.querySelector('.dt-scroll-head thead tr') || el.querySelector('thead tr'))
                : null;
            if (cfScope && cfHeadRow && cfScope.parentNode && !cfScope.parentNode.querySelector('.xf-column-filter-bar')) {
                var cfBar = document.createElement('div');
                cfBar.className = 'xf-column-filter-bar';
                cfBar.setAttribute('role', 'group');
                cfBar.setAttribute('aria-label', '按列筛选');
                Array.prototype.forEach.call(cfHeadRow.children, function (th, idx) {
                    // 标题为空的是选择列 / 明细列 / 操作列，没有可筛选的语义，跳过
                    var title = (th.textContent || '').trim();
                    if (title === '') return;
                    var input = document.createElement('input');
                    input.type = 'text';
                    input.className = 'form-control form-control-sm';
                    input.placeholder = '筛选 ' + title;
                    input.setAttribute('aria-label', '按' + title + '筛选');
                    var timer = null;
                    input.addEventListener('input', function () {
                        var value = this.value;
                        clearTimeout(timer);
                        // 300ms 防抖：避免逐字符发起服务端请求
                        timer = setTimeout(function () {
                            try { table.column(idx).search(value).draw(); } catch (e) { /* noop */ }
                        }, 300);
                    });
                    cfBar.appendChild(input);
                });
                // 有可筛选列才插入（全空时不产生空容器占用布局空间）
                if (cfBar.children.length) {
                    cfScope.parentNode.insertBefore(cfBar, cfScope);
                }
            }
        }

        // 过滤工具栏（filter_bar）：变更 => 拼查询参数 => 重载
        // 过滤工具栏交互（select2 / radio / tree / slider / autocomplete）与搜索字段提交
        // 统一由 XFAdmin.bindSearchPanel 接管，见文件末尾定义；此处不再单独绑定，
        // 避免同一表单被多个 submit 监听各提交一次（重复请求的直接成因）。

        // ===== 搜索 / 过滤面板：统一绑定 =====
        // 面板可能同时含搜索字段（data-xf-search）与过滤控件（data-filter），
        // 由 bindSearchPanel 一次性接管：采集 → 拼参数 → 重载 / 本地列过滤。
        if (_searchPanel) {
            XFAdmin.bindSearchPanel(table, el, _searchPanel, config);
        }
        // 快捷筛选标签（参照 FastAdmin 状态切换），复用搜索面板的唯一提交入口
        if (config.quickFilters) {
            XFAdmin.bindQuickFilters(el);
        }

        // ===== 交互增强：行明细展开（点击首列按钮展开行内详情） =====
        if (config.rowDetail) {
            XFAdmin.bindRowDetail(table, el, config.rowDetail);
        }
        // ===== 交互增强：批量选择 + 批量操作栏 =====
        if (config.bulk) {
            XFAdmin.bindBulk(table, el, config.bulk);
        }

        // 固定列（CSS sticky 实现）
        // config.fixedColumns = {left:N, right:M, indexes:{列索引:'left'|'right'}}
        //  - left/right：兼容旧的「前 N 列 / 后 M 列」连续规则；
        //  - indexes：精确指定任意列（含中间列）及其固定方向，由 PHP normalizeFixedColumns 归一化产出；
        //    两者合并去重，indexes 优先。支持冻结首列、尾列及任意中间列场景。
        if (config.fixedColumns && (config.fixedColumns.left || config.fixedColumns.right || Object.keys(config.fixedColumns.indexes || {}).length)) {
            var applySticky = function () {
                var wrapper = el.closest('.dt-container') || el.closest('.dataTables_wrapper') || el.parentElement;
                if (!wrapper) return;
                // 只处理 DT 容器下的顶层表格（表体 + 表头克隆表）。单元格渲染器 / 子行详情
                // 可能内嵌 <table>（如 tableHtml / showDetail 回调输出），若一并按列索引加
                // sticky，会把内嵌表格的 td 错误固定，造成详情区视觉错乱。
                var tables = Array.prototype.filter.call(wrapper.querySelectorAll('table'), function (t) {
                    return !t.parentElement || !t.parentElement.closest('table');
                });
                // 总列数以 DataTables API 为准，回退 thead 首行单元格数。
                // 不能用 tbody 首行推算：row_group / 空状态 / child 详情行的首行是
                // <tr><td colspan=N>（仅 1 个单元格），据此 total=1 会让除首列外的
                // 所有固定列被丢弃。
                var api = el.__xfTable;
                var total = 0;
                if (api && typeof api.columns === 'function') {
                    try { total = api.columns().count(); } catch (e) { total = 0; }
                }
                if (!total) {
                    var headRow = el.querySelector('thead tr');
                    total = headRow ? headRow.children.length : 0;
                }
                if (!total) return;
                // 量列宽用「真实数据行」：跳过含 colspan>1 的分组行 / 空状态行 / child 详情行。
                // 空数据时无真实行，回退 thead 首行单元格（列宽与表体一致）。
                var isPlainRow = function (tr) {
                    var cs = Array.from(tr.children);
                    if (!cs.length || cs.length > total) return false;
                    return cs.every(function (c) {
                        var span = parseInt(c.getAttribute('colspan') || '1', 10);
                        return (isNaN(span) ? 1 : span) <= 1;
                    });
                };
                var bodyRows = el.querySelectorAll('tbody tr');
                var measureRow = null;
                for (var bi = 0; bi < bodyRows.length; bi++) {
                    if (isPlainRow(bodyRows[bi])) { measureRow = bodyRows[bi]; break; }
                }
                var headCells = el.querySelector('thead tr');
                var cells = measureRow ? Array.from(measureRow.children)
                    : (headCells ? Array.from(headCells.children) : []);
                if (!cells.length) return;
                var nLeft = config.fixedColumns.left || 0;
                var nRight = config.fixedColumns.right || 0;
                var indexMap = config.fixedColumns.indexes || {};
                // 统一解析为「列索引 => 方向」：先连续规则，再精确 indexes 覆盖
                var sideByIdx = {};
                for (var li = 0; li < nLeft && li < total; li++) { sideByIdx[li] = 'left'; }
                for (var ri = 0; ri < nRight && ri < total; ri++) { sideByIdx[total - 1 - ri] = 'right'; }
                Object.keys(indexMap).forEach(function (k) {
                    var ci = parseInt(k, 10);
                    if (ci >= 0 && ci < total) sideByIdx[ci] = indexMap[k] === 'right' ? 'right' : 'left';
                });
                // 左右两侧各自按「从边缘向内」顺序累计偏移：
                // 左侧第 k 个固定列偏移 = 其左侧所有左固定列宽度之和；右侧同理反向累计。
                var leftOffsets = {}, rightOffsets = {};
                var leftIdxs = Object.keys(sideByIdx).filter(function (k) { return sideByIdx[k] === 'left'; }).map(Number).sort(function (a, b) { return a - b; });
                var rightIdxs = Object.keys(sideByIdx).filter(function (k) { return sideByIdx[k] === 'right'; }).map(Number).sort(function (a, b) { return b - a; });
                var acc = 0;
                leftIdxs.forEach(function (ci) { leftOffsets[ci] = acc; if (cells[ci]) acc += cells[ci].getBoundingClientRect().width; });
                acc = 0;
                rightIdxs.forEach(function (ci) { rightOffsets[ci] = acc; if (cells[ci]) acc += cells[ci].getBoundingClientRect().width; });
                tables.forEach(function (t) {
                    t.querySelectorAll('tr').forEach(function (tr) {
                        var trCells = Array.from(tr.children);
                        // 分组行 / 空状态行 / child 详情行是整行一个 colspan=N 的 td：
                        // 不能按列索引给它们加 sticky（否则详情区被错误冻结并遮挡内容）。
                        var isSpanRow = trCells.some(function (c) {
                            var span = parseInt(c.getAttribute('colspan') || '1', 10);
                            return !isNaN(span) && span > 1;
                        });
                        trCells.forEach(function (cell, idx) {
                            cell.classList.remove('xf-dt-sticky', 'xf-dt-sticky-end');
                            cell.style.left = ''; cell.style.right = '';
                            if (isSpanRow) return;
                            if (leftOffsets[idx] != null) {
                                cell.classList.add('xf-dt-sticky');
                                cell.style.left = leftOffsets[idx] + 'px';
                            } else if (rightOffsets[idx] != null) {
                                cell.classList.add('xf-dt-sticky', 'xf-dt-sticky-end');
                                cell.style.right = rightOffsets[idx] + 'px';
                            }
                        });
                    });
                });
            };
            // 同一 el 被重复初始化时先清理旧监听，避免 jQuery/resize/RO 重复绑定累积
            if (typeof el.__xfStickyCleanup === 'function') {
                el.__xfStickyCleanup();
                delete el.__xfStickyCleanup;
            }
            var stickyTimer = null;
            var scheduleSticky = function () { clearTimeout(stickyTimer); stickyTimer = setTimeout(applySticky, 50); };
            var stickyEvents = 'init.dt draw.dt column-visibility.dt columns.adjusted.dt';
            var $stickyEl = null;
            if (global.jQuery) {
                // init.dt 首次数据加载完成即触发；draw.dt 每次重绘；columns.adjusted.dt 列宽重算
                $stickyEl = global.jQuery(el);
                $stickyEl.on(stickyEvents, scheduleSticky);
            } else {
                el.addEventListener('draw.dt', scheduleSticky);
                el.addEventListener('init.dt', scheduleSticky);
            }
            scheduleSticky();
            window.addEventListener('resize', scheduleSticky);
            // 存储事件引用在元素上，供外部调用 XFAdmin.destroyTableSticky(el) 清理。
            // 必须解绑 DataTable 事件 + 清 timer：否则表格 destroy 后在同一 el 上重建时，
            // 旧 handler 仍挂在 el 上累积（每次重建多一份 applySticky），造成重复计算与泄漏。
            el.__xfStickyCleanup = function () {
                clearTimeout(stickyTimer);
                if ($stickyEl) $stickyEl.off(stickyEvents, scheduleSticky);
                else {
                    el.removeEventListener('draw.dt', scheduleSticky);
                    el.removeEventListener('init.dt', scheduleSticky);
                }
                window.removeEventListener('resize', scheduleSticky);
            };
            // ResizeObserver 监听容器尺寸变化（侧边栏折叠等）
            var wrapper = el.closest('.dt-container') || el.closest('.dataTables_wrapper') || el.parentElement;
            if (wrapper && typeof ResizeObserver !== 'undefined') {
                var ro = new ResizeObserver(function () { scheduleSticky(); });
                ro.observe(wrapper);
                // 存储 observer，供手动 disconnect
                var origCleanup = el.__xfStickyCleanup;
                el.__xfStickyCleanup = function () { try { ro.disconnect(); } catch (_) {} if (origCleanup) origCleanup(); };
            }
        }
        return table;
    });

    /* 获取已初始化的 DataTable 实例：XFAdmin.table('dt-users') */
    XFAdmin.table = function (idOrEl) {
        var el = typeof idOrEl === 'string' ? document.getElementById(idOrEl) : idOrEl;
        return el ? el.__xfTable : null;
    };

    /* 重载表格数据（服务端模式重新请求，本地模式重绘）；url 可选（切换数据源） */
    XFAdmin.reloadTable = function (idOrEl, url) {
        var table = XFAdmin.table(idOrEl);
        if (!table) return;
        if (table.ajax && table.ajax.url()) {
            if (url) table.ajax.url(url);
            table.ajax.reload(null, false);
        } else {
            table.draw(false);
        }
    };

    /* 清理表格的 sticky 表头监听器（resize + ResizeObserver）。
       页面动态移除表格时调用，避免内存泄漏。 */
    XFAdmin.destroyTableSticky = function (idOrEl) {
        var el = typeof idOrEl === 'string' ? document.getElementById(idOrEl) : idOrEl;
        if (el && typeof el.__xfStickyCleanup === 'function') {
            el.__xfStickyCleanup();
            delete el.__xfStickyCleanup;
        }
    };

    /* ---- 表格内下拉菜单防裁剪 -------------------------------------------------
     * 根因：DataTable 开启 scrollX/scrollY 时会创建 .dt-scroll-body 滚动容器，
     * 其 overflow:auto 会将内部 .dropdown-menu（position:absolute）的下半部分
     * 裁剪掉，表现为"更多"按钮的下拉菜单被下一行遮挡。
     *
     * 解决方案：监听 Bootstrap shown.bs.dropdown 事件，检测到菜单位于滚动容器内时，
     * 将菜单改为 position:fixed 并用 getBoundingClientRect() 计算视口坐标，
     * 使其脱离 overflow 裁剪上下文（与 TopNav 菜单的 place() 同策略）。
     * ----------------------------------------------------------------- */
    /* 表格内下拉菜单防裁剪的时序根因说明：
     * Bootstrap 5 dropdown 在 shown 事件之后仍有一次 Popper 定位收尾（在
     * requestAnimationFrame 中），会用 position:absolute + transform 覆盖我们
     * 同步写入的 fixed，导致菜单最终仍被推到视口外（如 left:2302px），表现为
     * "更多"按钮的下拉菜单飞出屏幕、看似"不弹出"。因此 fixed 定位必须延迟到
     * 下一帧执行（晚于 Bootstrap 收尾），才能稳定覆盖。 */
    var _dtDropdownFixInited = false;
    function initDtDropdownFix() {
        if (_dtDropdownFixInited) return;
        _dtDropdownFixInited = true;
        // 提升触发按钮所在的冻结列单元格（.xf-dt-sticky）的 z-index：
        // 根因——菜单虽被 JS 设为 position:fixed，但仍在祖先 .xf-dt-sticky
        // （position:sticky + z-index:3，自身构成独立层叠上下文）之内。
        // 该上下文把所有后代（含 fixed 菜单）封印在 z-index:3 这一层；
        // 其它行的 .xf-dt-sticky 同为 z-index:3，DOM 靠后 → 后绘制覆盖先绘制，
        // 于是“下一行的冻结单元格”盖住了第一行单元格里的弹出菜单（被遮挡）。
        // 解法：展开时把当前行的冻结列单元格临时提到极高 z-index，
        // 使其整体（含其内的 fixed 菜单）盖过所有其它行；关闭时还原。
        var _raisedCell = null;   // 记录当前被提升的冻结列单元格，供关闭时还原
        function raiseSticky(trigger) {
            var cell = trigger.closest('.xf-dt-sticky');
            if (!cell || cell.__xfRaised) return null;
            cell.__xfRaised = true;
            cell.__xfOrigZ = cell.style.zIndex;
            cell.style.zIndex = '1060';
            _raisedCell = cell;
            return cell;
        }
        function lowerSticky(cell) {
            if (!cell || !cell.__xfRaised) return;
            cell.style.zIndex = cell.__xfOrigZ || '';
            delete cell.__xfRaised;
            delete cell.__xfOrigZ;
            if (_raisedCell === cell) _raisedCell = null;
        }
        function placeMenu(menu, trigger) {
            var r = trigger.getBoundingClientRect();
            var vw = document.documentElement.clientWidth;
            var vh = document.documentElement.clientHeight;
            // 清除 Popper 注入的 absolute/transform/inset，改用 fixed + 视口坐标
            menu.style.position = 'fixed';
            menu.style.zIndex = '1061';    // 高于 sticky 单元格(1060)，确保菜单在行上下文内最上层
            menu.style.inset = 'auto';      // 复位 Popper 可能写入的 inset 逻辑属性
            menu.style.transform = 'none'; // 清除 Popper 的 translate 偏移
            menu.style.top = r.bottom + 'px';
            menu.style.left = r.left + 'px';
            // 右边界翻转：超出视口右侧时向左偏移（菜单在按钮右侧展开）
            var estW = menu.offsetWidth || 160;
            if (r.left + estW > vw) {
                menu.style.left = Math.max(8, vw - estW - 8) + 'px';
            }
            // 下边界翻转：超出视口底部时向上翻转（避免被裁切/溢出）
            var mh = menu.offsetHeight;
            if (r.bottom + mh > vh && r.top - mh > 0) {
                menu.style.top = (r.top - mh) + 'px';
            }
        }
        function resolveMenu(e) {
            var trigger = e.target;
            var menu = trigger && trigger.nextElementSibling;
            if (!menu || !menu.classList.contains('dropdown-menu')) {
                // 防御性兼容：从 dropdown 容器内取菜单
                var drop = (trigger && trigger.closest && trigger.closest('.dropdown, .btn-group')) || null;
                menu = drop ? drop.querySelector('.dropdown-menu') : null;
                if (!menu) return null;
            }
            return menu;
        }
        // 展开时：延迟一帧 fixed 定位，脱离滚动容器/冻结列裁剪上下文
        document.addEventListener('shown.bs.dropdown', function (e) {
            var menu = resolveMenu(e);
            if (!menu) return;
            // 仅处理 DataTable 滚动容器 / 冻结列（xf-dt-sticky）/ 表格内场景。
            // 扩展触发条件：兼容「表格尚未初始化为 DataTables（无 .dataTable 类）」
            // 或「操作按钮位于 .xf-row-actions 行操作栏」等边界场景，确保管理员列表等
            // 页面的「更多」下拉也能被固定定位处理（避免被滚动容器/冻结列裁剪、飞出视口）。
            var inDt = menu.closest('.dt-scroll-body')
                || menu.closest('.dataTables_scrollBody')
                || menu.closest('.xf-dt-sticky')
                || menu.closest('.dataTable')
                || menu.closest('.xf-row-actions');
            if (!inDt) {
                var _tbl = menu.closest('table');
                if (!_tbl || _tbl.getAttribute('data-xf') !== 'datatable') {
                    return;
                }
            }
            var trigger = e.target;
            // ★ 延迟到下一帧：晚于 Bootstrap/Popper 的 shown 收尾，确保 fixed 不被覆盖
            requestAnimationFrame(function () {
                raiseSticky(trigger);   // 提升当前行冻结列层级，避免被下一行遮挡
                placeMenu(menu, trigger);
            });
        });
        // 关闭时清理 inline style，避免干扰后续正常布局
        document.addEventListener('hidden.bs.dropdown', function (e) {
            var menu = resolveMenu(e);
            // 还原被提升的冻结列单元格（用 _raisedCell 直接还原，不依赖 menu 状态）
            lowerSticky(_raisedCell);
            if (!menu) return;
            if (menu.style.position === 'fixed' || menu.closest('.dt-scroll-body, .dataTables_scrollBody, .xf-dt-sticky, .dataTable')) {
                menu.style.position = '';
                menu.style.zIndex = '';
                menu.style.top = '';
                menu.style.left = '';
                menu.style.transform = '';
                menu.style.inset = '';
            }
        });
    }
    initDtDropdownFix();  // 在脚本加载时即注册全局委托监听（无需等待 DOM Ready）

    /* 圆形应用启动器（#apps-dropdown-rounded）：
       菜单较宽，打开时根据视口右边界做翻转，避免溢出；并支持打开时 Esc 关闭。 */
    function initAppsDropdown() {
        document.addEventListener('shown.bs.dropdown', function (e) {
            var toggle = e.relatedTarget;
            if (! toggle || ! toggle.classList.contains('dropdown-toggle')) return;
            var menu = toggle.parentElement.querySelector('#apps-dropdown-rounded');
            if (! menu) return;
            requestAnimationFrame(function () {
                var r = toggle.getBoundingClientRect();
                var mw = menu.offsetWidth || 300;
                if (r.left + mw > window.innerWidth - 8) {
                    menu.style.insetInlineStart = 'auto';
                    menu.style.insetInlineEnd = '0';
                }
                toggle.addEventListener('keydown', function onEsc(ev) {
                    if (ev.key === 'Escape') { bootstrap.Dropdown.getOrCreateInstance(toggle).hide(); }
                    toggle.removeEventListener('keydown', onEsc);
                });
            });
        });
    }
    initAppsDropdown();

    /* 通用「记录详情闭环页」操作面板：审批 / 驳回 / 分配 / 回复 / 评价 / 派发 / 转派 等。
       点击后确认（或要求输入）并提交到演示接收端点，成功写入处理时间线（演示闭环）。 */
    function initRecordDetailOps() {
        document.addEventListener('click', function (e) {
            // 详情操作面板 / 看板卡片快捷操作 / 表格行按钮（data-xf-op 领域动作统一处理）
            var btn = e.target.closest('[data-xf-op]');
            if (! btn || btn.tagName === 'A' && btn.getAttribute('href')) return;
            // 表格行内的 data-xf-op 按钮由表格行操作委托（act=ajax）处理：若此处再处理，
            // confirm/prompt 会双重触发（原生 prompt 弹两次）、op 端点可能重复提交。
            if (btn.closest('table')) return;
            e.preventDefault();
            var op = btn.getAttribute('data-xf-op');
            var confirmText = btn.getAttribute('data-xf-confirm');
            var promptText = btn.getAttribute('data-xf-prompt');
            var promptKey = btn.getAttribute('data-xf-arg') || 'comment';
            var attach = btn.getAttribute('data-xf-attach') === '1' || btn.getAttribute('data-xf-attach') === 'true';
            var dataset = btn.getAttribute('data-xf-dataset');
            var rid = btn.getAttribute('data-xf-id');
            var doSubmit = function (extra) {
                extra = extra || {};
                var panel = btn.closest('.xf-op-panel');
                btn.disabled = true;
                var payload = Object.assign({ _op: op, dataset: dataset, id: rid }, extra);
                XFAdmin.request('/admin/api/enterprise/op', {
                    method: 'POST',
                    data: payload,
                }).then(function (res) {
                    btn.disabled = false;
                    if (res && res.ok) {
                        XFAdmin.toast({ body: '操作「' + (btn.textContent.trim()) + '」已提交', variant: 'success' });
                        // 向时间线插入新节点（演示闭环）：找到最近的 timeline 组件
                        var tl = document.querySelector('.timeline, .xf-timeline');
                        if (tl) {
                            var now = new Date();
                            var hh = ('0' + now.getHours()).slice(-2) + ':' + ('0' + now.getMinutes()).slice(-2);
                            var node = document.createElement('div');
                            node.className = 'timeline-item';
                            var imgSrc = (extra && extra.image) ? String(extra.image) : '';
                            if (imgSrc && /^images\//i.test(imgSrc)) {
                                // 相对 images/ 前缀 → 推断资源基址（页面任意 /images/ 资源的前缀），
                                // 避免解析成 /admin/app/.../images/ 404
                                var imgBase = '';
                                var anyImg = document.querySelector('img[src*="/images/"]');
                                if (anyImg) {
                                    var hit = anyImg.getAttribute('src').split('/images/')[0];
                                    if (hit && hit.indexOf('//') < 0) imgBase = hit;
                                }
                                imgSrc = imgBase + '/' + imgSrc;
                            }
                            var imgHtml = (imgSrc && (imgSrc.indexOf('http') === 0 || imgSrc.indexOf('/images/') >= 0 || imgSrc.indexOf('images/') === 0))
                                ? '<div class="d-flex align-items-center gap-2 mt-2"><img src="' + imgSrc.replace(/[&<>"']/g, function (c) {
                                    return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
                                }) + '" class="img-thumbnail" style="width:88px;height:88px;object-fit:cover" onerror="this.style.display=\'none\'" alt="回复图片">'
                                + '<span class="text-muted small">附图片回复</span></div>' : '';
                            node.innerHTML = '<div class="timeline-icon bg-success-subtle text-success"><i class="ti ti-circle-check"></i></div>'
                                + '<div class="timeline-content"><div class="d-flex justify-content-between"><span class="fw-medium">' + escapeHtml(btn.textContent.trim()) + ' 完成</span>'
                                + '<span class="text-muted small">今天 ' + hh + '</span></div>'
                                + '<p class="text-muted mb-0 small">操作角色：当前管理员</p>'
                                + imgHtml + '</div>';
                            var list = tl.querySelector('.timeline-list, .timeline');
                            if (list) list.insertBefore(node, list.firstChild);
                            else tl.insertBefore(node, tl.firstChild);
                        }
                    } else {
                        XFAdmin.toast({ body: (res && res.data && (res.data.message || res.data.msg)) || '操作失败', variant: 'danger' });
                    }
                }).catch(function () {
                    btn.disabled = false;
                    XFAdmin.toast({ body: '网络错误，请稍后重试', variant: 'danger' });
                });
            };
            if (promptText) {
                if (attach && typeof XFAdmin.promptFields === 'function') {
                    // 图片回复类动作：内容 + 可选图片 URL 双输入，回调收到 {comment, image}
                    XFAdmin.promptFields({
                        title: promptText,
                        fields: [
                            { name: 'comment', label: '内容', placeholder: '请输入内容', required: true },
                            { name: 'image', label: '图片（可选）', placeholder: 'https://… 或 images/…', required: false },
                        ],
                        onOk: function (vals) { doSubmit(vals || {}); },
                    });
                    return;
                }
                // 需要输入的动作（回复 / 评价 / 转派 / 入库数量 等）：弹出输入框
                if (typeof XFAdmin.prompt === 'function') {
                    XFAdmin.prompt({ title: promptText, confirmText: '提交', cancelText: '取消', onOk: function (val) {
                        var extra = {}; extra[promptKey] = val; doSubmit(extra);
                    } });
                } else {
                    var val = window.prompt(promptText);
                    if (val !== null) { var extra = {}; extra[promptKey] = val; doSubmit(extra); }
                }
            } else if (confirmText) {
                if (typeof XFAdmin.confirm === 'function') {
                    XFAdmin.confirm({ title: confirmText, confirmText: '确认', cancelText: '取消', onOk: doSubmit });
                } else if (window.confirm(confirmText)) {
                    doSubmit();
                }
            } else {
                doSubmit();
            }
        });
    }
    initRecordDetailOps();

    /* 任务清单面板（TaskList 组件）：勾选切换完成态 + 过滤（全部/进行中/已完成）。 */
    function initTaskList() {
        document.addEventListener('click', function (e) {
            var box = e.target.closest('.xf-task-check');
            if (box) {
                var item = box.closest('.xf-task-item');
                if (item) {
                    var done = box.checked;
                    item.classList.toggle('xf-task-done', done);
                    item.setAttribute('data-done', done ? '1' : '0');
                }
                return;
            }
            var fbtn = e.target.closest('.xf-task-filter button[data-filter]');
            if (fbtn) {
                var group = fbtn.closest('.xf-task-filter');
                group.querySelectorAll('button').forEach(function (b) { b.classList.remove('active'); b.classList.add('btn-light'); });
                fbtn.classList.add('active'); fbtn.classList.remove('btn-light');
                var f = fbtn.getAttribute('data-filter');
                var list = fbtn.closest('.xf-tasklist').querySelector('.xf-task-group');
                list.querySelectorAll('.xf-task-item').forEach(function (it) {
                    var show = f === 'all' || (f === 'done' && it.getAttribute('data-done') === '1') || (f === 'active' && it.getAttribute('data-done') !== '1');
                    it.style.display = show ? '' : 'none';
                });
            }
        });
    }
    initTaskList();

    /* 弹窗关闭事件全局桥接：当某弹窗（编辑/新增/详情）由 DataTable 行操作打开且
       内部表单已成功保存后关闭时，派发的 xf:dialog-closed 事件在此被任何表格页面接收。
       页面可监听该事件自行决定是否刷新（默认仅在 saved=true 且带回 tableId 时刷新对应表格）。 */
    document.addEventListener('xf:dialog-closed', function (e) {
        var d = e.detail || {};
        if (d.tableId) {
            var el = document.getElementById(d.tableId);
            if (el && el.__xfTable) {
                // 保存成功 -> 刷新；其余关闭 -> 不刷新（由弹窗逻辑已保证 only-saved 才置位）
                if (d.saved) XFAdmin.reloadTable(el);
            }
        }
    });

    /* ------------------------------------------------------------------
     * 表格单元格交互（全局事件委托，一次绑定）：
     * - [data-xf-copy]           点击复制
     * - .xf-cell-switch          状态开关（可选 AJAX 提交）
     * - .xf-cell-input           单元格输入框（change 时可选 AJAX 提交）
     * - [data-xf-act]            行操作按钮（ajax / view / copy-row / 自定义事件）
     * ---------------------------------------------------------------- */
    function rowOf(target) {
        var tr = target.closest('tr');
        var tableEl = target.closest('table');
        var table = tableEl && tableEl.__xfTable;
        if (table && tr) {
            try { return table.row(tr).data() || null; } catch (e) { return null; }
        }
        return null;
    }

    document.addEventListener('click', function (e) {
        // 点击复制
        var copyEl = e.target.closest('[data-xf-copy]');
        if (copyEl) {
            XFAdmin.copyText(copyEl.getAttribute('data-xf-copy'));
            return;
        }
        // 单元格时间线「查看全部」
        var tlBtn = e.target.closest('.xf-cell-tl-more');
        if (tlBtn) {
            var events = [];
            try { events = JSON.parse(tlBtn.getAttribute('data-xf-tl') || '[]'); } catch (tlErr) { events = []; }
            XFAdmin.dialog({
                title: tlBtn.getAttribute('data-xf-tl-title') || '时间线',
                size: 'lg',
                body: XFAdmin.timelineHtml(events)
            });
            return;
        }
        // 按钮切换（toggle 渲染器）
        var tgl = e.target.closest('.xf-cell-toggle');
        if (tgl) {
            var next = tgl.getAttribute('data-xf-state') !== '1';
            var value = next ? tgl.getAttribute('data-xf-on') : tgl.getAttribute('data-xf-off');
            var applyState = function (state) {
                tgl.setAttribute('data-xf-state', state ? '1' : '0');
                tgl.className = 'btn btn-sm xf-cell-toggle ' +
                    (state ? tgl.getAttribute('data-xf-on-class') : tgl.getAttribute('data-xf-off-class'));
                tgl.innerHTML = '<i class="ti ti-' + (state ? 'check' : 'ban') + ' me-1"></i>' +
                    escapeHtml(state ? tgl.getAttribute('data-xf-on-label') : tgl.getAttribute('data-xf-off-label'));
            };
            document.dispatchEvent(new CustomEvent('xf:toggle', {
                detail: {
                    el: tgl, value: value,
                    field: tgl.getAttribute('data-xf-field'),
                    id: tgl.getAttribute('data-xf-id'),
                    row: rowOf(tgl)
                }
            }));
            var tglUrl = tgl.getAttribute('data-xf-url');
            if (!tglUrl) { applyState(next); return; }
            tgl.disabled = true;
            var payload = {};
            payload[tgl.getAttribute('data-xf-field') || 'status'] = value;
            payload.id = tgl.getAttribute('data-xf-id');
            XFAdmin.request(tglUrl, { method: 'POST', data: payload }).then(function (res) {
                tgl.disabled = false;
                if (res.ok) {
                    applyState(next);
                    XFAdmin.toast({ body: (res.data && res.data.message) || '状态已更新', variant: 'success' });
                }
            });
            return;
        }
        // 二维码放大查看
        var qrEl = e.target.closest('.xf-cell-qr');
        if (qrEl) {
            var qrtxt = qrEl.getAttribute('data-xf-qr');
            if (qrtxt && typeof qrcode === 'function') {
                try {
                    var big = qrcode(0, 'M');
                    big.addData(qrtxt);
                    big.make();
                    var bsvg = big.createSvgTag(6, 8, '', '')
                        .replace('fill="white"', 'fill="#ffffff"')
                        .replace('fill="black"', 'fill="#000000"');
                    var dataUrl = big.createDataURL(6, 8);
                    var actions = '<a class="btn btn-sm btn-primary" download="qrcode.gif" href="' + dataUrl + '">下载图片</a>';
                    if (/^https?:/i.test(qrtxt)) {
                        actions = '<a class="btn btn-sm btn-primary" href="' + encodeURI(qrtxt) + '" target="_blank" rel="noopener">打开链接</a> ' + actions;
                    }
                    XFAdmin.dialog({
                        title: '二维码', size: 'sm',
                        body: '<div class="text-center p-3" style="max-width:320px;margin:auto">' + bsvg + '</div>'
                            + '<div class="text-center pb-3">' + actions + '</div>',
                    });
                } catch (e) { XFAdmin.toast({ body: '二维码生成失败', variant: 'danger' }); }
            }
            return;
        }
        // 行操作按钮
        var actEl = e.target.closest('[data-xf-act]');
        if (!actEl) return;
        var act = actEl.getAttribute('data-xf-act');
        var row = rowOf(actEl);
        var tableEl = actEl.closest('table');

        // 自定义事件：任何 action 均派发 xf:action，供业务侧监听扩展
        var detail = { action: act, row: row, el: actEl, table: tableEl && tableEl.__xfTable };
        document.dispatchEvent(new CustomEvent('xf:action', { detail: detail }));
        if (actEl.getAttribute('data-xf-event')) {
            document.dispatchEvent(new CustomEvent(actEl.getAttribute('data-xf-event'), { detail: detail }));
            return;
        }

        if (act === 'copy-row') {
            XFAdmin.copyText(JSON.stringify(row || {}, null, 2), '行数据已复制');
            return;
        }
        if (act === 'view') {
            var viewCfg = null;
            try { viewCfg = JSON.parse(actEl.getAttribute('data-xf-view') || 'null'); } catch (vErr) { viewCfg = null; }
            XFAdmin.viewRow(row, viewCfg || undefined, tableEl);
            return;
        }
        if (act === 'edit') {
            var editCfg;
            try { editCfg = JSON.parse(actEl.getAttribute('data-xf-edit') || '{}'); } catch (err) { editCfg = {}; }
            XFAdmin.editRow(row, editCfg, tableEl);
            return;
        }
        // 删除闭环：确认 -> 请求后端（DELETE）-> 刷新表格；本地数据源无 URL 时直接移除行
        if (act === 'delete') {
            var delUrl = actEl.getAttribute('data-xf-url');
            var delMsg = actEl.getAttribute('data-xf-confirm') || '确定删除该记录？此操作不可恢复。';
            var doDelete = function () {
                var tr = actEl.closest('tr');
                var dtIns = tableEl && tableEl.__xfTable;
                var removeLocal = function () {
                    if (dtIns && tr) { try { dtIns.row(tr).remove().draw(false); } catch (rmErr) { /* noop */ } }
                };
                if (!delUrl) {
                    removeLocal();
                    XFAdmin.toast({ body: '删除成功', variant: 'success' });
                    return;
                }
                actEl.disabled = true;
                XFAdmin.request(delUrl, { method: actEl.getAttribute('data-xf-method') || 'DELETE' }).then(function (res) {
                    actEl.disabled = false;
                    if (res.ok) {
                        XFAdmin.toast({ body: (res.data && res.data.message) || '删除成功', variant: 'success' });
                        if (dtIns && dtIns.ajax && dtIns.ajax.url()) XFAdmin.reloadTable(tableEl);
                        else removeLocal();
                    }
                });
            };
            // 气泡卡片（Popover）确认：在被点击按钮旁显示取消/确定，避免全屏遮罩
            if (actEl.getAttribute('data-xf-confirm-popover')) {
                XFAdmin.popoverConfirm(actEl, delMsg, doDelete);
            } else {
                XFAdmin.confirm({ title: '删除确认', text: delMsg, icon: 'warning' }, doDelete);
            }
            return;
        }
        if (act === 'ajax') {
            var url = actEl.getAttribute('data-xf-url');
            if (!url) return;
            // 领域管理动作（data-xf-op）：向 op 端点提交 _op + dataset + id [+ 输入值]
            var opName = actEl.getAttribute('data-xf-op');
            var opDataset = actEl.getAttribute('data-xf-dataset');
            var opArgKey = actEl.getAttribute('data-xf-arg') || 'comment';
            var rowId = (row && row.id !== undefined) ? row.id : (actEl.getAttribute('data-xf-id') || '');
            var doIt = function (promptVal) {
                actEl.disabled = true;
                var payload = null;
                if (opName) {
                    payload = { _op: opName, dataset: opDataset || '', id: rowId };
                    if (promptVal !== undefined && promptVal !== null && promptVal !== '') {
                        payload[opArgKey] = promptVal;
                    }
                }
                XFAdmin.request(url, { method: actEl.getAttribute('data-xf-method') || 'POST', data: payload }).then(function (res) {
                    actEl.disabled = false;
                    if (res.ok) {
                        XFAdmin.toast({ body: (res.data && res.data.message) || '操作成功', variant: 'success' });
                        if (actEl.getAttribute('data-xf-reload') && tableEl) XFAdmin.reloadTable(tableEl);
                    }
                });
            };
            var confirmMsg = actEl.getAttribute('data-xf-confirm');
            var promptMsg = actEl.getAttribute('data-xf-prompt');
            if (promptMsg) {
                if (typeof XFAdmin.prompt === 'function') {
                    XFAdmin.prompt({ text: promptMsg }, function (val) { doIt(val); });
                } else {
                    var pv = window.prompt(promptMsg);
                    if (pv !== null) doIt(pv);
                }
            } else if (confirmMsg) {
                XFAdmin.confirm(confirmMsg, function () { doIt(); });
            } else {
                doIt();
            }
        }
        if (act === 'download') {
            var dlUrl = actEl.getAttribute('data-xf-url');
            if (!dlUrl) return;
            var a = document.createElement('a');
            a.href = dlUrl;
            if (!/^https?:/i.test(dlUrl)) a.setAttribute('download', ''); // 同源强制触发下载
            a.target = '_blank';
            a.rel = 'noopener';
            document.body.appendChild(a);
            a.click();
            a.remove();
            return;
        }
        if (act === 'print') {
            var printUrl = actEl.getAttribute('data-xf-url');
            var printTitle = actEl.getAttribute('data-xf-title') || (row && row[actEl.getAttribute('data-xf-name') || 'name']) || '';
            if (printUrl) {
                // 带打印框架的弹窗（iframe 内触发 window.print）
                XFAdmin.pageDialog(printUrl, { title: printTitle || '打印', size: 'lg', frame: true, onMount: function (frame) {
                    try { frame.contentWindow.focus(); frame.contentWindow.print(); } catch (e) { /* 跨域时由子页自行打印 */ }
                } });
                return;
            }
            // 无 url：以弹窗形式展示当前行数据并调用浏览器打印
            var html = '<table class="table table-sm"><tbody>';
            Object.keys(row || {}).forEach(function (k) {
                if (typeof row[k] === 'object') return;
                html += '<tr><th class="text-nowrap">' + escapeHtml(k) + '</th><td>' + escapeHtml(String(row[k])) + '</td></tr>';
            });
            html += '</tbody></table>';
            XFAdmin.pageDialog(html, { title: '打印预览 · ' + printTitle, size: 'md' }).then(function (dlg) {
                try { (dlg.el.querySelector('.modal-body') || window).ownerDocument.defaultView.print(); } catch (e) { window.print(); }
            });
            return;
        }
        if (act === 'share') {
            // 复制共享链接（data-xf-url 或当前行拼出的 url），失败回退为提示
            var shareUrl = actEl.getAttribute('data-xf-url') || (row ? location.origin + location.pathname + '#row-' + (row.id || '') : '');
            var shareMsg = actEl.getAttribute('data-xf-title') || '链接已复制，去分享吧';
            if (navigator.share && !actEl.getAttribute('data-xf-noshare')) {
                try { navigator.share({ title: document.title, url: shareUrl }).catch(function () {}); return; } catch (e) { /* 降级复制 */ }
            }
            XFAdmin.copyText(shareUrl, shareMsg);
            return;
        }
    });

    /**
     * 确认弹窗（全包唯一实现，返回 Promise<boolean>，两种调用方式兼容）：
     *   XFAdmin.confirm('确定删除？', onOk, onCancel)
     *   XFAdmin.confirm({ title, text, icon, confirmText, cancelText }).then(function (ok) {...})
     */
    /**
     * 气泡卡片（Popover）确认：在被点击锚点元素旁显示卡片，内含确认文案、取消/确定按钮。
     * 优先用 Bootstrap Popover（依赖 Popper），缺失时降级为 XFAdmin.confirm。
     * @param {HTMLElement} anchor 触发元素（删除按钮）
     * @param {string} msg 提示文案
     * @param {Function} onConfirm 用户点击“确定”后的回调
     */
    XFAdmin.popoverConfirm = function (anchor, msg, onConfirm) {
        if (!global.bootstrap || !global.bootstrap.Popover) {
            XFAdmin.confirm({ text: msg, icon: 'warning' }, onConfirm);
            return;
        }
        var confirmed = false;
        var card = document.createElement('div');
        card.className = 'xf-popover-confirm card border-0 shadow';
        card.innerHTML =
            '<div class="card-body p-3" style="width:240px">' +
            '<div class="d-flex align-items-start gap-2 mb-3">' +
            '<i class="ti ti-alert-triangle text-warning fs-4 flex-shrink-0 mt-1"></i>' +
            '<div class="xf-popover-msg small"></div>' +
            '</div>' +
            '<div class="d-flex justify-content-end gap-2">' +
            '<button type="button" class="btn btn-sm btn-light xf-pop-cancel">取消</button>' +
            '<button type="button" class="btn btn-sm btn-danger xf-pop-ok">确定</button>' +
            '</div></div>';
        card.querySelector('.xf-popover-msg').textContent = msg;

        var pop = new global.bootstrap.Popover(anchor, {
            content: card,
            html: true,
            sanitize: false,
            placement: 'left',
            trigger: 'manual',
            container: document.body,
            customClass: 'xf-popover-confirm-wrap'
        });
        // onDoc 的移除统一放进 clean()：此前只有「点卡片外」这条路径会解绑，
        // 点确定/取消时监听器与其闭包（持有 card/anchor/pop）会永久泄漏在 document 上。
        var onDoc = null;
        var clean = function () {
            if (onDoc) { document.removeEventListener('click', onDoc, true); onDoc = null; }
            try { pop && pop.dispose && pop.dispose(); } catch (e) {}
        };
        pop.show();
        // 绑定卡片内按钮
        card.querySelector('.xf-pop-cancel').addEventListener('click', function () { clean(); });
        card.querySelector('.xf-pop-ok').addEventListener('click', function () {
            if (confirmed) return; confirmed = true;
            clean();
            try { onConfirm && onConfirm(); } catch (err) { console.error('[XFAdmin] popoverConfirm', err); }
        });
        // 点击卡片外区域关闭
        setTimeout(function () {
            onDoc = function (e) {
                if (card.contains(e.target)) return;
                if (anchor.contains(e.target)) return;
                clean();
            };
            document.addEventListener('click', onDoc, true);
        }, 0);
    };

    /**
     * 通用确认对话框。
     * 优先 SweetAlert2，其次 Bootstrap Modal，最后原生 confirm。
     */
    XFAdmin.confirm = function (message, onOk, onCancel) {
        var opts = (message && typeof message === 'object') ? Object.assign({}, message) : { text: str(message) };
        if (typeof onOk === 'function' && !opts.onOk) opts.onOk = onOk;
        if (typeof onCancel === 'function' && !opts.onCancel) opts.onCancel = onCancel;
        var settled = false;
        var finish;
        var promise = new Promise(function (resolve) {
            finish = function (ok) {
                if (settled) return;
                settled = true;
                resolve(!!ok);
                try { if (ok) { opts.onOk && opts.onOk(); } else { opts.onCancel && opts.onCancel(); } }
                catch (err) { console.error('[XFAdmin] confirm callback', err); }
            };
        });

        if (global.Swal) {
            global.Swal.fire({
                title: opts.title || '确认操作',
                text: opts.text || '',
                icon: opts.icon || 'question',
                showCancelButton: true,
                confirmButtonText: opts.confirmText || '确定',
                cancelButtonText: opts.cancelText || '取消',
                customClass: { confirmButton: 'btn btn-primary me-2 mt-2', cancelButton: 'btn btn-light mt-2' },
                buttonsStyling: false
            }).then(function (r) { finish(r.isConfirmed); });
            return promise;
        }
        if (global.bootstrap && global.bootstrap.Modal) {
            var modalEl = document.getElementById('xf-confirm-modal');
            if (!modalEl) {
                modalEl = document.createElement('div');
                modalEl.id = 'xf-confirm-modal';
                modalEl.className = 'modal fade';
                modalEl.tabIndex = -1;
                modalEl.innerHTML = '<div class="modal-dialog modal-dialog-centered modal-sm"><div class="modal-content">' +
                    '<div class="modal-body text-center pt-4"><i class="ti ti-alert-circle text-warning" style="font-size:2.5rem"></i>' +
                    '<p class="mt-2 mb-0 xf-confirm-msg"></p></div>' +
                    '<div class="modal-footer border-0 justify-content-center pb-4">' +
                    '<button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">取消</button>' +
                    '<button type="button" class="btn btn-sm btn-danger xf-confirm-ok">确定</button></div></div></div>';
                document.body.appendChild(modalEl);
            }
            modalEl.querySelector('.xf-confirm-msg').textContent = opts.text || opts.title || '确认操作？';
            var modal = global.bootstrap.Modal.getOrCreateInstance(modalEl);
            var okBtn = modalEl.querySelector('.xf-confirm-ok');
            var newOk = okBtn.cloneNode(true);
            okBtn.parentNode.replaceChild(newOk, okBtn);
            newOk.addEventListener('click', function () {
                modal.hide();
                finish(true);
            });
            var onHidden = function () {
                modalEl.removeEventListener('hidden.bs.modal', onHidden);
                finish(false); // 未点确定即关闭 => 取消
            };
            modalEl.addEventListener('hidden.bs.modal', onHidden);
            modal.show();
            return promise;
        }
        finish(window.confirm(opts.text || opts.title || '确认操作？'));
        return promise;
    };

    /**
     * 通用输入对话框（回复 / 评价 / 转派 / 入库数量 等需要文本的动作）。
     * 优先 SweetAlert2，其次原生 prompt。
     */
    XFAdmin.prompt = function (message, onOk, onCancel) {
        var opts = (message && typeof message === 'object') ? Object.assign({}, message) : { text: str(message) };
        if (typeof onOk === 'function' && !opts.onOk) opts.onOk = onOk;
        if (typeof onCancel === 'function' && !opts.onCancel) opts.onCancel = onCancel;
        var settled = false;
        var finish;
        var promise = new Promise(function (resolve) {
            finish = function (val) {
                if (settled) return;
                settled = true;
                resolve(val);
                try { if (val !== null && val !== undefined && val !== false) { opts.onOk && opts.onOk(val); } else { opts.onCancel && opts.onCancel(); } }
                catch (err) { console.error('[XFAdmin] prompt callback', err); }
            };
        });
        if (global.Swal) {
            global.Swal.fire({
                title: opts.title || '请输入',
                text: opts.text || '',
                input: opts.input || 'text',
                inputPlaceholder: opts.placeholder || '',
                showCancelButton: true,
                confirmButtonText: opts.confirmText || '提交',
                cancelButtonText: opts.cancelText || '取消',
                customClass: { confirmButton: 'btn btn-primary me-2 mt-2', cancelButton: 'btn btn-light mt-2' },
                buttonsStyling: false
            }).then(function (r) { finish(r.isConfirmed ? (r.value !== undefined ? r.value : '') : false); });
            return promise;
        }
        finish(window.prompt(opts.text || opts.title || '请输入'));
        return promise;
    };

    /* 多字段输入对话框（图片回复等动作）：
     *   XFAdmin.promptFields({ title, fields: [{name,label,placeholder,required,type}], onOk(values) })
     * 优先 SweetAlert2 html 表单；回退到逐个 window.prompt。回调收到 { name: value } 对象。 */
    XFAdmin.promptFields = function (opts) {
        var fields = (opts && opts.fields) || [];
        var onOk = (opts && opts.onOk) || function () {};
        if (global.Swal && fields.length) {
            var html = '';
            for (var i = 0; i < fields.length; i++) {
                var f = fields[i];
                var inputId = 'xf-pf-' + i;
                // 字段定义常由后端配置驱动，进入 Swal 的 html 上下文前必须转义（属性逃逸 → XSS）
                html += '<div class="text-start mb-2">'
                    + '<label class="form-label d-block mb-1" for="' + inputId + '">' + escapeHtml(f.label || f.name || '') + '</label>';
                if (f.type === 'textarea' || (f.name && (f.name.indexOf('comment') >= 0 || f.name.indexOf('content') >= 0 || f.name.indexOf('reason') >= 0))) {
                    html += '<textarea id="' + inputId + '" class="form-control" rows="3" placeholder="' + escapeHtml(f.placeholder || '') + '"></textarea>';
                } else {
                    html += '<input id="' + inputId + '" class="form-control" type="text" placeholder="' + escapeHtml(f.placeholder || '') + '">';
                }
                html += '</div>';
            }
            global.Swal.fire({
                title: opts.title || '请输入',
                html: html,
                showCancelButton: true,
                confirmButtonText: opts.confirmText || '提交',
                cancelButtonText: opts.cancelText || '取消',
                customClass: { confirmButton: 'btn btn-primary me-2 mt-2', cancelButton: 'btn btn-light mt-2' },
                buttonsStyling: false,
                preConfirm: function () {
                    var vals = {};
                    for (var j = 0; j < fields.length; j++) {
                        var el = document.getElementById('xf-pf-' + j);
                        vals[fields[j].name] = el ? el.value : '';
                        if (fields[j].required && !vals[fields[j].name]) {
                            global.Swal.showValidationMessage('请输入' + (fields[j].label || fields[j].name));
                            return false;
                        }
                    }
                    return vals;
                }
            }).then(function (r) {
                if (r.isConfirmed && r.value) { onOk(r.value); }
            });
            return;
        }
        // 回退：Bootstrap Modal 多字段表单（不依赖 SweetAlert2）
        if (global.bootstrap && global.bootstrap.Modal && fields.length) {
            var modalId = 'xf-prompt-fields-modal';
            var modalEl = document.getElementById(modalId);
            if (!modalEl) {
                modalEl = document.createElement('div');
                modalEl.id = modalId;
                modalEl.className = 'modal fade';
                modalEl.tabIndex = -1;
                modalEl.setAttribute('data-bs-backdrop', 'static');
                modalEl.innerHTML = '<div class="modal-dialog"><div class="modal-content">' +
                    '<div class="modal-header"><h5 class="modal-title xf-pf-title"></h5>' +
                    '<button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>' +
                    '<div class="modal-body xf-pf-body"></div>' +
                    '<div class="modal-footer">' +
                    '<button type="button" class="btn btn-light" data-bs-dismiss="modal">取消</button>' +
                    '<button type="button" class="btn btn-primary xf-pf-ok">提交</button></div></div></div>';
                document.body.appendChild(modalEl);
            }
            modalEl.querySelector('.xf-pf-title').textContent = opts.title || '请输入';
            var body = modalEl.querySelector('.xf-pf-body');
            body.innerHTML = '';
            for (var m = 0; m < fields.length; m++) {
                var fm = fields[m];
                var idm = 'xf-pfm-' + m;
                var wrap = document.createElement('div');
                wrap.className = 'mb-2';
                var lbl = document.createElement('label');
                lbl.className = 'form-label d-block mb-1';
                lbl.textContent = fm.label || fm.name || '';
                var input;
                if (fm.type === 'textarea' || (fm.name && (fm.name.indexOf('comment') >= 0 || fm.name.indexOf('content') >= 0 || fm.name.indexOf('reason') >= 0))) {
                    input = document.createElement('textarea');
                    input.rows = 3;
                } else {
                    input = document.createElement('input');
                    input.type = 'text';
                }
                input.className = 'form-control';
                input.id = idm;
                input.placeholder = fm.placeholder || '';
                wrap.appendChild(lbl);
                wrap.appendChild(input);
                body.appendChild(wrap);
            }
            var mInst = global.bootstrap.Modal.getOrCreateInstance ? global.bootstrap.Modal.getOrCreateInstance(modalEl) : new global.bootstrap.Modal(modalEl);
            var okBtn = modalEl.querySelector('.xf-pf-ok');
            var onOkClick = function () {
                var res = {};
                for (var n = 0; n < fields.length; n++) {
                    var el = document.getElementById('xf-pfm-' + n);
                    res[fields[n].name] = el ? el.value : '';
                    if (fields[n].required && !res[fields[n].name]) { el && el.focus(); return; }
                }
                mInst.hide();
                onOk(res);
            };
            okBtn.onclick = onOkClick;
            mInst.show();
            var first = document.getElementById('xf-pfm-0');
            first && first.focus();
            return;
        }
        // 最终回退：逐个 window.prompt
        var vals = {};
        for (var k = 0; k < fields.length; k++) {
            var fv = window.prompt((fields[k].label || fields[k].name) + (fields[k].required ? '' : '（可选）') + '：', '');
            if (fv === null) return;
            vals[fields[k].name] = fv;
        }
        onOk(vals);
    };

    /* ------------------------------------------------------------------
     * 行详情弹窗（多布局详情引擎）
     *   XFAdmin.viewRow(row)                        默认键值对布局（自动复用表格列头中文名与列渲染器）
     *   XFAdmin.viewRow(row, '标题')                向后兼容：字符串标题
     *   XFAdmin.viewRow(row, cfg, tableEl)          个性化配置：
     *     cfg.title      标题模板，支持 {field} 占位（如 '客户详情 - {name}'）
     *     cfg.size       弹窗尺寸 sm|lg|xl（默认 lg）
     *     cfg.layout     kv | profile | tabs | sections | template（省略时按 sections/template 自动推断）
     *     cfg.labels     {field: '中文名'} 补充/覆盖列头名
     *     cfg.fields     kv 布局字段白名单及顺序
     *     cfg.exclude    排除字段
     *     cfg.cols       kv 布局列数 1|2
     *     cfg.header     profile 头部 {avatar: 'avatar字段', title: '{name}', sub: '{email}', badge: {field, map}}
     *     cfg.template   layout=template 时的 HTML 模板（{field} 占位，值自动转义）
     *     cfg.sections   分区数组 [{title, icon, type, fields|field|template, columns, cols}]
     *                    type: kv | table | timeline | stats | tags | progress | images | html
     *     cfg.renderers  {field: {type: 'money', ...}} 指定字段用 cellRenderers 渲染
     *     cfg.ajax       详情接口 URL 模板（如 '/api/users/{id}'），打开时拉取并合并到行数据
     * ---------------------------------------------------------------- */

    /* 时间线 HTML（详情弹窗 / 单元格「查看全部」共用） */
    XFAdmin.timelineHtml = function (list) {
        if (!Array.isArray(list) || !list.length) return '<div class="text-muted">暂无记录</div>';
        var html = '<div class="xf-view-tl">';
        list.forEach(function (ev) {
            var t = typeof ev === 'string' ? { title: ev } : (ev || {});
            html += '<div class="xf-view-tl-item"><span class="xf-view-tl-dot bg-' + escapeHtml(t.color || 'primary') + '"></span>' +
                '<div class="xf-view-tl-body">' +
                (t.time ? '<div class="text-muted fs-12">' + escapeHtml(t.time) + '</div>' : '') +
                '<div class="fw-medium">' + (t.icon ? '<i class="' + escapeHtml(t.icon) + ' me-1"></i>' : '') + escapeHtml(t.title || '') + '</div>' +
                (t.text ? '<div class="text-muted fs-13">' + escapeHtml(t.text) + '</div>' : '') +
                (t.user ? '<div class="text-muted fs-12 mt-1"><i class="ti ti-user me-1"></i>' + escapeHtml(t.user) + '</div>' : '') +
                '</div></div>';
        });
        return html + '</div>';
    };

    XFAdmin.viewRow = function (row, cfg, tableEl) {
        row = row || {};
        if (typeof cfg === 'string') cfg = { title: cfg };
        cfg = cfg || {};
        var meta = (tableEl && tableEl.__xfColMeta) || {};

        function labelOf(k) {
            return (cfg.labels && cfg.labels[k]) || (meta[k] && meta[k].label) || k;
        }

        function detailVal(k, data) {
            var v = data[k];
            var r = cfg.renderers && cfg.renderers[k];
            if (r) {
                var rc = typeof r === 'string' ? { type: r } : r;
                var fn = XFAdmin.cellRenderers[rc.type];
                if (fn) { try { return fn(v, data, rc, null); } catch (re) { /* fallthrough */ } }
            }
            if (meta[k] && typeof meta[k].render === 'function') {
                try { return meta[k].render(v, 'display', data, null); } catch (me) { /* fallthrough */ }
            }
            if (v == null || v === '') return '<span class="text-muted">-</span>';
            if (typeof v === 'object') return '<pre class="mb-0 fs-12 bg-light rounded p-2 text-break">' + escapeHtml(JSON.stringify(v, null, 2)) + '</pre>';
            return escapeHtml(v);
        }

        function pickKeys(data, fields) {
            var keys = fields && fields.length ? fields.slice() : Object.keys(data);
            var exclude = cfg.exclude || [];
            return keys.filter(function (k) {
                if (!k || k.charAt(0) === '_') return false;
                if (exclude.indexOf(k) !== -1) return false;
                return typeof data[k] !== 'function';
            });
        }

        function kvHtml(keys, data, cols) {
            var colCls = cols === 2 ? ' col-md-6' : ' col-12';
            var html = '<div class="row g-0 xf-view-kv">';
            keys.forEach(function (k) {
                html += '<div class="col-12' + (cols === 2 ? ' col-md-6' : '') + '"><div class="xf-view-kv-item">' +
                    '<div class="xf-view-kv-label">' + escapeHtml(labelOf(k)) + '</div>' +
                    '<div class="xf-view-kv-value">' + detailVal(k, data) + '</div></div></div>';
            });
            void colCls;
            return html + '</div>';
        }

        function statsHtml(fields, data) {
            var items = (fields || []).map(function (f) { return typeof f === 'string' ? { field: f } : f; });
            var html = '<div class="row g-2 text-center">';
            items.forEach(function (it) {
                var v = data[it.field];
                html += '<div class="col"><div class="xf-view-stat bg-' + escapeHtml(it.color || 'primary') + '-subtle">' +
                    (it.icon ? '<i class="' + escapeHtml(it.icon) + ' fs-4 text-' + escapeHtml(it.color || 'primary') + '"></i>' : '') +
                    '<div class="fs-4 fw-bold text-' + escapeHtml(it.color || 'primary') + '">' +
                    escapeHtml(it.prefix || '') + escapeHtml(v == null ? '-' : v) + escapeHtml(it.suffix || '') + '</div>' +
                    '<div class="text-muted fs-12">' + escapeHtml(it.label || labelOf(it.field)) + '</div></div></div>';
            });
            return html + '</div>';
        }

        function tableHtml(sec, data) {
            var rows = data[sec.field];
            if (!Array.isArray(rows) || !rows.length) return '<div class="text-muted">暂无数据</div>';
            var columns = sec.columns;
            if (!columns) {
                columns = {};
                Object.keys(rows[0] || {}).forEach(function (k) { columns[k] = k; });
            }
            var keys = Object.keys(columns);
            var html = '<div class="table-responsive"><table class="table table-sm table-striped mb-0"><thead><tr>';
            keys.forEach(function (k) { html += '<th class="text-nowrap">' + escapeHtml(columns[k]) + '</th>'; });
            html += '</tr></thead><tbody>';
            rows.forEach(function (r) {
                html += '<tr>';
                keys.forEach(function (k) {
                    var v = r && r[k];
                    html += '<td>' + (v == null ? '<span class="text-muted">-</span>' : escapeHtml(typeof v === 'object' ? JSON.stringify(v) : v)) + '</td>';
                });
                html += '</tr>';
            });
            return html + '</tbody></table></div>';
        }

        function progressHtml(fields, data) {
            var items = (fields || []).map(function (f) { return typeof f === 'string' ? { field: f } : f; });
            var html = '';
            items.forEach(function (it) {
                var n = Math.max(0, Math.min(100, parseFloat(data[it.field]) || 0));
                var color = it.color || (n >= 80 ? 'success' : n >= 40 ? 'primary' : 'warning');
                html += '<div class="mb-2"><div class="d-flex justify-content-between fs-13 mb-1">' +
                    '<span>' + escapeHtml(it.label || labelOf(it.field)) + '</span><span class="text-muted">' + n + '%</span></div>' +
                    '<div class="progress" style="height:8px"><div class="progress-bar bg-' + escapeHtml(color) + '" style="width:' + n + '%"></div></div></div>';
            });
            return html || '<div class="text-muted">暂无数据</div>';
        }

        function imagesHtml(sec, data) {
            var list = data[sec.field];
            if (!Array.isArray(list) || !list.length) return '<div class="text-muted">暂无图片</div>';
            var size = sec.size || 72;
            return '<div class="d-flex flex-wrap gap-2">' + list.map(function (src) {
                return '<img src="' + escapeHtml(src) + '" alt="" class="rounded border" style="width:' + size + 'px;height:' + size + 'px;object-fit:cover">';
            }).join('') + '</div>';
        }

        function sectionHtml(sec, data) {
            var type = sec.type || 'kv';
            if (type === 'kv') return kvHtml(pickKeys(data, sec.fields), data, sec.cols || 2);
            if (type === 'timeline') return XFAdmin.timelineHtml(Array.isArray(data[sec.field]) ? data[sec.field] : (sec.items || []));
            if (type === 'table') return tableHtml(sec, data);
            if (type === 'stats') return statsHtml(sec.fields, data);
            if (type === 'tags') return XFAdmin.cellRenderers.tags(data[sec.field], data, sec, null);
            if (type === 'progress') return progressHtml(sec.fields, data);
            if (type === 'images') return imagesHtml(sec, data);
            if (type === 'html' || type === 'template') return XFAdmin.tpl(sec.template || '', data);
            return '';
        }

        function profileHeaderHtml(h, data) {
            h = h || {};
            var av = h.avatar ? str(data[h.avatar]) : '';
            var title = h.title ? tplRaw(h.title, data) : str(data.name || data.title || data.id || '详情');
            var sub = h.sub ? tplRaw(h.sub, data) : '';
            var badge = '';
            if (h.badge && h.badge.field) {
                var bv = data[h.badge.field];
                var bm = (h.badge.map || {})[bv];
                var bc = typeof bm === 'string' ? bm : (bm && bm.color) || 'secondary';
                var bl = (bm && bm.label != null) ? bm.label : bv;
                badge = ' <span class="badge bg-' + escapeHtml(bc) + '-subtle text-' + escapeHtml(bc) + ' align-middle">' + escapeHtml(bl == null ? '' : bl) + '</span>';
            }
            var imgHtml = av
                ? '<img src="' + escapeHtml(av) + '" class="rounded-circle flex-shrink-0" style="width:56px;height:56px;object-fit:cover" alt="">'
                : '<span class="rounded-circle bg-primary-subtle text-primary d-inline-flex align-items-center justify-content-center fw-bold fs-4 flex-shrink-0" style="width:56px;height:56px">' +
                  escapeHtml(str(title).charAt(0).toUpperCase()) + '</span>';
            return '<div class="d-flex align-items-center gap-3 pb-3 mb-3 border-bottom xf-view-profile">' + imgHtml +
                '<div class="min-w-0"><h5 class="mb-1 text-truncate">' + escapeHtml(title) + badge + '</h5>' +
                (sub ? '<div class="text-muted fs-13 text-truncate">' + escapeHtml(sub) + '</div>' : '') + '</div></div>';
        }

        function buildBody(data) {
            var layout = cfg.layout || (cfg.sections ? 'sections' : (cfg.template ? 'template' : 'kv'));
            var html = '';
            if (cfg.header || layout === 'profile') html += profileHeaderHtml(cfg.header, data);
            if (layout === 'template') return html + XFAdmin.tpl(cfg.template || '', data);
            if (cfg.sections && layout === 'tabs') {
                var uid = 'xfvt' + Math.random().toString(36).slice(2, 8);
                var nav = '<ul class="nav nav-tabs nav-bordered mb-3">';
                var panes = '<div class="tab-content">';
                cfg.sections.forEach(function (sec, i) {
                    nav += '<li class="nav-item"><button type="button" class="nav-link' + (i ? '' : ' active') + '" data-bs-toggle="tab" data-bs-target="#' + uid + '-' + i + '">' +
                        (sec.icon ? '<i class="' + escapeHtml(sec.icon) + ' me-1"></i>' : '') + escapeHtml(sec.title || ('标签 ' + (i + 1))) + '</button></li>';
                    panes += '<div class="tab-pane fade' + (i ? '' : ' show active') + '" id="' + uid + '-' + i + '">' + sectionHtml(sec, data) + '</div>';
                });
                return html + nav + '</ul>' + panes + '</div>';
            }
            if (cfg.sections) {
                cfg.sections.forEach(function (sec) {
                    html += '<div class="xf-view-section">' +
                        (sec.title ? '<h6 class="xf-view-section-title">' + (sec.icon ? '<i class="' + escapeHtml(sec.icon) + ' me-1"></i>' : '') + escapeHtml(sec.title) + '</h6>' : '') +
                        sectionHtml(sec, data) + '</div>';
                });
                return html;
            }
            return html + kvHtml(pickKeys(data, cfg.fields), data, cfg.cols || (layout === 'profile' ? 2 : 1));
        }

        var open = function (data) {
            XFAdmin.dialog({
                title: cfg.title ? tplRaw(cfg.title, data) : '详细信息',
                size: cfg.size || 'lg',
                body: buildBody(data)
            });
        };

        if (cfg.ajax) {
            XFAdmin.request(tplRaw(cfg.ajax, row)).then(function (res) {
                var extra = res.ok ? (res.data && (res.data.data || res.data)) : null;
                if (extra && typeof extra === 'object' && !Array.isArray(extra)) {
                    open(Object.assign({}, row, extra));
                } else {
                    open(row);
                }
            });
            return;
        }
        open(row);
    };

    /* ------------------------------------------------------------------
     * 列排序增强 XFAdmin.bindColumnSorting(table, el)
     *
     * 接管表头点击，实现与 FastAdmin 一致的排序语义：
     *  · 三态循环：未排序 → 升序(asc) → 降序(desc) → 取消排序
     *  · Shift + 点击：追加到当前排序集合（多列排序，按点击顺序生效）
     *  · 普通点击：清空其它列，仅对当前列排序（单列排序）
     *  · 取消排序时不携带任何排序参数，服务端按默认顺序返回
     *
     * 采用捕获阶段监听并阻止事件继续传播，抢在 DataTables 自身的
     * 表头监听之前接管，避免出现「一次点击排两次序」的叠加行为。
     * 实际参数由 ajax.data 统一转换为「字段名 + asc/desc」（见 buildServerParams）。
     * ------------------------------------------------------------------ */
    XFAdmin.bindColumnSorting = function (table, el) {
        var header = table.table().header();
        if (!header) return;

        // 可排序列判定：DataTables 给可排序表头加 dt-orderable-asc / dt-orderable-desc
        var isOrderable = function (th) {
            return /\bdt-orderable-(asc|desc)\b/.test(th.className || '');
        };

        var columnIndex = function (th) {
            try {
                var index = table.column(th).index();
                return (typeof index === 'number' && index >= 0) ? index : -1;
            } catch (e) {
                return -1;
            }
        };

        // 读取当前排序集合（统一成 [[列索引, 'asc'|'desc'], ...]）
        var readOrder = function () {
            var raw = table.order() || [];
            var normalized = [];
            for (var i = 0; i < raw.length; i++) {
                var item = raw[i];
                if (!item) continue;
                var idx = parseInt(item[0], 10);
                if (isNaN(idx)) continue;
                normalized.push([idx, String(item[1]).toLowerCase() === 'desc' ? 'desc' : 'asc']);
            }
            return normalized;
        };

        // 同步表头视觉状态：多列排序时在表头追加序号徽标（DataTables 自带的箭头保留）
        var syncBadges = function (order) {
            var heads = header.querySelectorAll('th');
            for (var i = 0; i < heads.length; i++) {
                var old = heads[i].querySelector('.xf-sort-rank');
                if (old) old.parentNode.removeChild(old);
                heads[i].removeAttribute('data-xf-sort-rank');
            }
            if (order.length < 2) return; // 单列排序无需序号
            order.forEach(function (item, position) {
                var th = null;
                try { th = table.column(item[0]).header(); } catch (e) { return; }
                if (!th) return;
                th.setAttribute('data-xf-sort-rank', String(position + 1));
                var badge = document.createElement('span');
                badge.className = 'xf-sort-rank badge bg-primary-subtle text-primary ms-1';
                badge.textContent = String(position + 1);
                th.appendChild(badge);
            });
        };

        header.addEventListener('click', function (ev) {
            var target = ev.target;
            var th = target && target.closest ? target.closest('th') : null;
            if (!th || !header.contains(th)) return;
            // 表头内的交互元素（全选框、列设置按钮、下拉菜单）不参与排序
            if (target.closest && target.closest('input,button,a,select,label,textarea,.dropdown-menu')) return;
            if (!isOrderable(th)) return;

            var index = columnIndex(th);
            if (index < 0) return;

            var current = readOrder();
            var position = -1;
            for (var i = 0; i < current.length; i++) {
                if (current[i][0] === index) { position = i; break; }
            }

            var next;
            if (position >= 0) {
                // 已参与排序：升序 → 降序 → 取消
                next = current.slice();
                if (next[position][1] === 'asc') {
                    next[position][1] = 'desc';
                } else {
                    next.splice(position, 1);
                }
            } else {
                // 未参与排序：Shift 追加（多列），否则重置为单列
                next = ev.shiftKey ? current.slice() : [];
                next.push([index, 'asc']);
            }

            ev.preventDefault();
            if (ev.stopImmediatePropagation) {
                ev.stopImmediatePropagation();
            } else {
                ev.stopPropagation();
            }

            table.order(next).draw();
            syncBadges(next);

            // 排序变化对外派发事件，便于业务侧联动（如记录用户偏好）
            try {
                el.dispatchEvent(new CustomEvent('xf:sort-change', {
                    bubbles: true,
                    detail: { order: next, multi: next.length > 1 }
                }));
            } catch (e) { /* 旧浏览器忽略 */ }
        }, true);

        // 初始多列排序也补上序号徽标（如 PHP 端配置了多个默认排序）
        syncBadges(readOrder());
    };

    /* ------------------------------------------------------------------
     * 搜索 / 过滤面板统一绑定 XFAdmin.bindSearchPanel(table, el, panel, config)
     *
     * 一个表格只有一个面板，内部可能同时包含：
     *  · 搜索字段：[data-xf-search="字段名"]，可带 [data-xf-search-op="like|=|>|..."]
     *  · 过滤控件：.xf-filter[data-filter="参数名"]，含 select 多选 / daterange /
     *    range / radio 组 / checkboxes 组 / tree / slider / autocomplete / custom
     *
     * 职责：
     *  1. 折叠展开（aria-expanded / aria-hidden / 图标切换，展开后聚焦首个控件）
     *  2. 统一采集所有控件值（服务端与本地两种模式共用同一份参数）
     *  3. 提交：服务端模式重建 ajax url 并 load；本地模式按列名做列搜索后 draw
     *  4. 重置：清空全部控件并重新查询
     *  5. searchAuto（即改即查）：输入防抖、下拉/单选变更即时查询
     *  6. 保留 select2 / radio / checkboxes / tree / slider 的富交互能力
     *
     * 此前 filterBar 与 customSearch 各自绑定一组 submit 监听，同一表单被提交两次
     * 导致一次点击发两次请求；本函数是唯一绑定入口，杜绝重复。
     * ------------------------------------------------------------------ */
    XFAdmin.bindSearchPanel = function (table, el, panel, config) {
        if (!panel) return;

        var _customSearchForm = panel.querySelector('form[data-xf-search-form]') || panel.querySelector('form');
        if (!_customSearchForm) return;

        var auto = !!(config && config.searchAuto);
        var baseUrl = null;

        // 记录干净的 ajax 基址（去掉动态查询串，避免多次提交后参数累积）
        var captureBaseUrl = function () {
            var raw = (table.ajax && table.ajax.url && typeof table.ajax.url() === 'string')
                ? table.ajax.url()
                : ((config && config.dt && config.dt.ajax) || '');
            if (typeof raw !== 'string' || raw === '') { baseUrl = ''; return; }
            var idx = raw.indexOf('?');
            if (idx >= 0) {
                // 只保留非搜索类参数（draw 等由 DataTables 自行管理，直接丢弃整段查询串更安全）
                raw = raw.slice(0, idx);
            }
            baseUrl = raw;
        };
        captureBaseUrl();

        // 读取单个控件的值
        var readValue = function (node) {
            var tag = (node.tagName || '').toLowerCase();
            var type = (node.getAttribute('type') || '').toLowerCase();
            if (type === 'checkbox') {
                return node.checked ? (node.value === '' || node.value === 'on' ? '1' : node.value) : '';
            }
            if (type === 'radio') {
                return node.checked ? node.value : '';
            }
            if (tag === 'select' && node.multiple) {
                return Array.prototype.slice.call(node.selectedOptions || []).map(function (o) { return o.value; }).join(',');
            }
            return (node.value || '').trim();
        };

        // 统一采集：搜索字段 + 过滤控件（同名字段以先出现者为准，避免覆盖）
        var collect = function () {
            var params = {};
            var ops = {};

            var put = function (name, value, op) {
                if (!name || value === '' || value === null || value === undefined) return;
                if (name in params) return;
                params[name] = value;
                if (op) ops[name] = op;
            };

            // 1) 搜索字段
            _customSearchForm.querySelectorAll('[data-xf-search]').forEach(function (node) {
                put(node.getAttribute('data-xf-search'), readValue(node), node.getAttribute('data-xf-search-op'));
            });

            // 2) 过滤控件：分组容器优先（内部控件不再单独采集）
            _customSearchForm.querySelectorAll('.xf-filter-radio[data-filter]').forEach(function (group) {
                var active = group.querySelector('.btn.active[data-value]');
                var value = active ? active.getAttribute('data-value') : '';
                put(group.getAttribute('data-filter'), value || '');
            });
            _customSearchForm.querySelectorAll('.xf-filter-checks[data-filter]').forEach(function (group) {
                var values = [];
                group.querySelectorAll('input[type=checkbox]:checked').forEach(function (cb) { values.push(cb.value); });
                put(group.getAttribute('data-filter'), values.join(','));
            });
            _customSearchForm.querySelectorAll('.xf-tree-filter[data-filter]').forEach(function (group) {
                var values = [];
                group.querySelectorAll('input.xf-tree-leaf:checked').forEach(function (cb) { values.push(cb.value); });
                put(group.getAttribute('data-filter'), values.join(','));
            });

            // 3) 普通过滤控件（排除上述分组内部元素与 custom 容器）
            _customSearchForm.querySelectorAll('.xf-filter[data-filter]').forEach(function (node) {
                if (node.classList.contains('xf-filter-radio') || node.classList.contains('xf-filter-checks')
                    || node.classList.contains('xf-tree-filter') || node.classList.contains('xf-filter-custom')) {
                    return;
                }
                if (node.closest('.xf-filter-radio, .xf-filter-checks, .xf-tree-filter')) return;
                if (node.matches('input[type=range]')) return; // 滑块由外层容器采集
                put(node.getAttribute('data-filter'), readValue(node), node.getAttribute('data-xf-filter-op'));
            });

            // 4) 滑块：成对 range 取区间
            _customSearchForm.querySelectorAll('[data-type=slider], [data-type=range-slider]').forEach(function (group) {
                var name = group.getAttribute('data-filter');
                if (!name) return;
                var ranges = group.querySelectorAll('input[type=range]');
                if (ranges.length >= 2) {
                    put(name + '_min', ranges[0].value || '');
                    put(name + '_max', ranges[1].value || '');
                } else if (ranges.length === 1) {
                    put(name, ranges[0].value || '');
                }
            });

            // 4.5) 完全自定义过滤控件：优先读取 data-xf-custom-value，
            // 否则在 document 上派发不可冒泡的 xf:filter-custom 事件（与文档契约一致），
            // 由宿主调用 detail.getValue(value) 回传值。
            _customSearchForm.querySelectorAll('.xf-filter-custom[data-filter]').forEach(function (node) {
                var name = node.getAttribute('data-filter');
                if (!name) return;
                var customValue = node.getAttribute('data-xf-custom-value');
                if (customValue === null) {
                    document.dispatchEvent(new CustomEvent('xf:filter-custom', {
                        bubbles: false,
                        detail: {
                            name: name,
                            el: node,
                            getValue: function (value) { customValue = value == null ? '' : String(value); }
                        }
                    }));
                }
                if (customValue !== null) {
                    put(name, String(customValue).trim(), node.getAttribute('data-xf-filter-op'));
                }
            });

            // 5) 快捷筛选标签：若搜索面板中不存在同名控件（或控件为空），采用标签选中值
            var quickBar = document.querySelector('.xf-dt-quick-filters[data-xf-quick-for="#' + el.id + '"]');
            if (quickBar) {
                var activeQuick = quickBar.querySelector('.xf-dt-quick.active[data-xf-quick-value]');
                if (activeQuick) {
                    var qName = activeQuick.getAttribute('data-xf-quick-name');
                    var qValue = activeQuick.getAttribute('data-xf-quick-value') || '';
                    if (qName && qValue !== '' && !(qName in params)) {
                        params[qName] = qValue;
                        if (!(qName in ops)) ops[qName] = '=';
                    }
                }
            }

            return { params: params, ops: ops };
        };

        // 对象 → 查询串（含 op 合成，如 op[name]=like）
        var toQuery = function (collected) {
            var pairs = [];
            Object.keys(collected.params).forEach(function (name) {
                pairs.push(encodeURIComponent(name) + '=' + encodeURIComponent(collected.params[name]));
            });
            var opKeys = Object.keys(collected.ops);
            if (opKeys.length) {
                opKeys.forEach(function (name) {
                    pairs.push(encodeURIComponent('op[' + name + ']') + '=' + encodeURIComponent(collected.ops[name]));
                });
            }
            return pairs.join('&');
        };

        // 本地模式：按字段名做列搜索（op 为精确匹配时用正则锚定）
        var applyLocally = function (collected) {
            var indexByName = {};
            try {
                table.columns().every(function () {
                    var src = this.dataSrc();
                    if (typeof src === 'string' && src) indexByName[src] = this.index();
                });
            } catch (e) { return; }

            table.columns().search('');
            table.search('');

            Object.keys(collected.params).forEach(function (name) {
                // 区间后缀（_from/_to/_min/_max）在本地模式下无法精确表达，跳过
                if (/_(?:from|to|min|max)$/.test(name)) return;
                var index = indexByName[name];
                if (index === undefined) return;
                var value = collected.params[name];
                var op = collected.ops[name] || 'like';
                // DataTables 列搜索：smart / regex / smart 组合；精确匹配用锚定正则
                if (op === '=') {
                    table.column(index).search('^' + value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '$', true, false, true);
                } else if (op === '!=') {
                    table.column(index).search('^(?!' + value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '$)', true, false, true);
                } else {
                    table.column(index).search(value);
                }
            });
            table.draw();
        };

        // 提交：服务端模式重建 url；本地模式做列搜索
        var applyCustomSearch = function () {
            var collected = collect();
            var query = toQuery(collected);

            if (baseUrl) {
                table.ajax.url(baseUrl + (query ? (baseUrl.indexOf('?') >= 0 ? '&' : '?') + query : '')).load();
            } else {
                applyLocally(collected);
            }

            // 高亮有生效条件的控件，便于用户识别当前筛选
            _customSearchForm.querySelectorAll('[data-xf-search], .xf-filter').forEach(function (node) {
                var hasValue = false;
                try { hasValue = String(readValue(node)).length > 0; } catch (e) { hasValue = false; }
                node.classList.toggle('is-filtering', !!hasValue);
            });

            try {
                el.dispatchEvent(new CustomEvent('xf:search', { bubbles: true, detail: collected }));
            } catch (e) { /* 忽略 */ }
        };

        // ---- 折叠展开 ----
        var toggle = document.querySelector('.xf-dt-search-toggle[data-xf-search-toggle="#' + el.id + '"]');
        if (toggle) {
            toggle.addEventListener('click', function () {
                var expanded = panel.classList.toggle('is-expanded');
                toggle.setAttribute('aria-expanded', expanded ? 'true' : 'false');
                panel.setAttribute('aria-hidden', expanded ? 'false' : 'true');
                var icon = toggle.querySelector('i');
                var labelNode = toggle.querySelector('.xf-search-label');
                if (icon) {
                    icon.classList.toggle('ti-search', !expanded);
                    icon.classList.toggle('ti-x', expanded);
                }
                if (labelNode) labelNode.textContent = expanded ? '收起' : '搜索';
                if (expanded) {
                    var first = _customSearchForm.querySelector('[data-xf-search], .xf-filter');
                    if (first && first.focus) first.focus();
                }
            });
        }

        // ---- 提交（唯一入口：点击搜索按钮与回车都走 submit）----
        _customSearchForm.addEventListener('submit', function (e) { e.preventDefault(); applyCustomSearch(); });

        // ---- 重置 ----
        var resetBtn = _customSearchForm.querySelector('[data-xf-search-reset]');
        if (resetBtn) {
            resetBtn.addEventListener('click', function () {
                _customSearchForm.querySelectorAll('[data-xf-search], .xf-filter').forEach(function (node) {
                    var type = (node.getAttribute('type') || '').toLowerCase();
                    if (type === 'checkbox' || type === 'radio') { node.checked = false; return; }
                    if (node.tagName === 'SELECT') {
                        if (node.multiple) {
                            Array.prototype.slice.call(node.options).forEach(function (o) { o.selected = false; });
                        } else {
                            node.value = '';
                        }
                        if (global.jQuery && global.jQuery.fn.select2) global.jQuery(node).trigger('change.select2');
                        return;
                    }
                    node.value = '';
                });
                _customSearchForm.querySelectorAll('.xf-filter-custom[data-xf-custom-value]').forEach(function (node) {
                    node.removeAttribute('data-xf-custom-value');
                });
                _customSearchForm.querySelectorAll('.xf-filter-checks input').forEach(function (cb) { cb.checked = false; });
                _customSearchForm.querySelectorAll('.xf-filter-radio').forEach(function (group) {
                    group.querySelectorAll('.btn').forEach(function (btn, i) { btn.classList.toggle('active', i === 0); });
                });
                _customSearchForm.querySelectorAll('.xf-tree-filter input.xf-tree-leaf').forEach(function (cb) { cb.checked = false; });
                applyCustomSearch();
            });
        }

        // ---- select2 富交互（多选 / 可搜索）----
        if (global.jQuery && global.jQuery.fn.select2) {
            _customSearchForm.querySelectorAll('select[multiple], select.xf-filter-s2').forEach(function (sel) {
                global.jQuery(sel).select2({
                    width: '100%',
                    placeholder: sel.getAttribute('data-placeholder') || '全部',
                    allowClear: true,
                    dropdownParent: global.jQuery(_customSearchForm)
                });
            });
            global.jQuery(_customSearchForm).on('change', 'select[multiple], select.xf-filter-s2', function () {
                if (auto) applyCustomSearch()
            });
        }

        // ---- radio 组 ----
        _customSearchForm.querySelectorAll('.xf-filter-radio').forEach(function (group) {
            group.addEventListener('click', function (ev) {
                var btn = ev.target.closest('[data-value]');
                if (!btn) return;
                group.querySelectorAll('.btn').forEach(function (b) { b.classList.remove('active'); });
                btn.classList.add('active');
                if (auto) applyCustomSearch()
            });
        });

        // ---- tree / checkboxes ----
        _customSearchForm.querySelectorAll('.xf-tree-filter input.xf-tree-leaf, .xf-filter-checks input').forEach(function (cb) {
            cb.addEventListener('change', function () { if (auto) applyCustomSearch() });
        });

        // ---- 即改即查（searchAuto）----
        if (auto) {
            var autoTimer = null;
            // 自定义过滤控件值变化时，宿主在控件上派发可冒泡的 xf:custom-change 即可触发查询
            _customSearchForm.addEventListener('xf:custom-change', function () {
                clearTimeout(autoTimer);
                autoTimer = setTimeout(applyCustomSearch, 200);
            });
            var timer = null;
            _customSearchForm.querySelectorAll('[data-xf-search], .xf-filter').forEach(function (node) {
                var type = (node.getAttribute('type') || '').toLowerCase();
                var tag = (node.tagName || '').toLowerCase();
                if (tag === 'select' || type === 'checkbox' || type === 'radio' || type === 'range' || type === 'date'
                    || type === 'datetime-local' || type === 'month' || type === 'week' || type === 'color') {
                    node.addEventListener('change', applyCustomSearch);
                } else {
                    node.addEventListener('input', function () {
                        clearTimeout(timer);
                        timer = setTimeout(applyCustomSearch, 400);
                    });
                }
            });
        }

        // 展开状态初始化（PHP 可配 search_expand=true 默认展开）
        if (panel.classList.contains('is-expanded')) {
            panel.setAttribute('aria-hidden', 'false');
        }
    };

    /* ------------------------------------------------------------------
     * 快捷筛选标签 XFAdmin.bindQuickFilters(el)
     *
     * 点击标签时同步「标签选中态」与「搜索面板同名字段」，随后通过
     * submit 事件复用 bindSearchPanel 的唯一提交入口，绝不新增第二条
     * 请求通道（避免与搜索面板重复提交）。
     * ------------------------------------------------------------------ */
    XFAdmin.bindQuickFilters = function (el) {
        var bar = document.querySelector('.xf-dt-quick-filters[data-xf-quick-for="#' + el.id + '"]');
        if (!bar) return;
        var panel = document.querySelector('.xf-dt-search-panel[data-xf-search-for="#' + el.id + '"]');
        var form = panel ? (panel.querySelector('form[data-xf-search-form]') || panel.querySelector('form')) : null;

        bar.addEventListener('click', function (ev) {
            var btn = ev.target.closest ? ev.target.closest('.xf-dt-quick') : null;
            if (!btn || !bar.contains(btn)) return;
            ev.preventDefault();

            var name = btn.getAttribute('data-xf-quick-name') || '';
            var value = btn.getAttribute('data-xf-quick-value') || '';

            bar.querySelectorAll('.xf-dt-quick').forEach(function (b) {
                var active = b === btn;
                b.classList.toggle('active', active);
                b.setAttribute('aria-pressed', active ? 'true' : 'false');
            });

            // 同步搜索面板里同名字段，保持「面板显示」与「实际查询」一致
            if (form && name) {
                form.querySelectorAll('[data-xf-search="' + name + '"]').forEach(function (ctrl) {
                    ctrl.value = value;
                    ctrl.classList.toggle('is-filtering', value !== '');
                });
                form.querySelectorAll('.xf-filter[data-filter="' + name + '"]').forEach(function (ctrl) {
                    ctrl.value = value;
                    ctrl.classList.toggle('is-filtering', value !== '');
                });
                // 唯一提交入口：由 bindSearchPanel 的 submit 监听接管
                form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
            } else {
                // 无搜索面板时派发业务事件，由业务侧自行处理
                el.dispatchEvent(new CustomEvent('xf:quick-filter', {
                    bubbles: true,
                    detail: { name: name, value: value }
                }));
            }
        });
    };

    /* ------------------------------------------------------------------
     * 行明细展开 XFAdmin.bindRowDetail(table, el, cfg)
     *   table  DataTables 实例
     *   el     表格 DOM 元素
     *   cfg    true 或 { columns: [字段列表] }（仅展示指定字段）
     * 点击首列「明细」按钮，用 row.child() 展开该行全部字段的键值详情。
     * ------------------------------------------------------------------ */
    XFAdmin.bindRowDetail = function (table, el, cfg) {
        var $el = global.jQuery ? global.jQuery(el) : null;
        if (! $el) return;

        // 为每一行的明细列注入展开/收起按钮
        function fill() {
            table.rows().every(function () {
                var tr = this.node();
                var td = $el.find(tr).children('td.xf-dt-detail-col');
                if (td.length && ! td.data('xfFilled')) {
                    td.addClass('xf-dt-detail-cell');
                    td.html('<button type="button" class="btn btn-sm btn-ghost text-secondary xf-dt-detail-toggle" aria-label="展开/收起详情">' +
                        '<i class="ti ti-chevron-right"></i></button>');
                    td.data('xfFilled', 1);
                }
            });
        }

        // 构建行详情 HTML（复用表头标题 + 当前行数据）
        function detailHtml(rowData) {
            var initCols = (table.settings().init() && table.settings().init().columns) || [];
            var fields = cfg && cfg.columns && cfg.columns.length ? cfg.columns : null;
            var html = '<div class="xf-dt-detail-wrap p-3 bg-light-subtle">';
            html += '<dl class="row g-2 mb-0 xf-dt-detail-list">';
            var shown = 0;
            for (var i = 0; i < initCols.length; i++) {
                var c = initCols[i];
                if (c.data == null) continue;                       // 跳过明细/选择等辅助列
                if (fields && fields.indexOf(c.data) === -1) continue;
                var v = rowData[c.data];
                if (v == null) v = '';
                if (typeof v === 'object') v = JSON.stringify(v);
                html += '<dt class="col-5 col-md-3 text-muted small mb-1">' + escapeHtml(c.title || c.data) + '</dt>' +
                        '<dd class="col-7 col-md-9 small mb-1 text-break">' + escapeHtml(String(v)) + '</dd>';
                shown++;
            }
            if (shown === 0) {
                html += '<dt class="col-12 text-muted small">无可展示字段</dt>';
            }
            return html + '</dl></div>';
        }

        fill();
        $el.on('click', 'button.xf-dt-detail-toggle', function (e) {
            e.preventDefault();
            var tr = global.jQuery(this).closest('tr');
            var row = table.row(tr);
            var icon = global.jQuery(this).find('i');
            if (row.child.isShown()) {
                row.child.hide();
                tr.removeClass('xf-dt-detail-open');
                icon.removeClass('ti-chevron-down').addClass('ti-chevron-right');
            } else {
                row.child(detailHtml(row.data())).show();
                tr.addClass('xf-dt-detail-open');
                icon.removeClass('ti-chevron-right').addClass('ti-chevron-down');
            }
        });
        // 重绘后重新注入按钮（DataTables 重排行节点）
        $el.on('draw.dt', function () { fill(); });
    };

    /* ------------------------------------------------------------------
     * 批量操作 XFAdmin.bindBulk(table, el, cfg)
     *   cfg = { checkbox:true, actions:[{label,icon,class,url,method,confirm,reload}] }
     * 提供行复选框 + 表头全选 + 批量操作栏（选中后显示），提交时 {ids} 占位
     * 自动替换为逗号分隔的选中行 id（取自行数据的 id 字段）。
     * ------------------------------------------------------------------ */
    XFAdmin.bindBulk = function (table, el, cfg) {
        var $el = global.jQuery ? global.jQuery(el) : null;
        if (! $el) return;
        var $bar = global.jQuery('.xf-dt-bulk[data-dt="' + el.id + '"]');

        // 注入行复选框
        function fillRows() {
            table.rows().every(function () {
                var tr = this.node();
                var td = $el.find(tr).children('td.xf-dt-select-col');
                if (td.length && ! td.data('xfFilled')) {
                    td.addClass('xf-dt-select-cell');
                    td.html('<input type="checkbox" class="form-check-input xf-dt-row-check" aria-label="选择该行">');
                    td.data('xfFilled', 1);
                }
            });
        }
        // 注入表头全选框
        function fillHead() {
            var th = $el.find('thead th.xf-dt-select-col');
            if (th.length && ! th.data('xfFilled')) {
                th.html('<input type="checkbox" class="form-check-input xf-dt-select-all" aria-label="全选本页">');
                th.data('xfFilled', 1);
            }
        }
        // 收集选中行 id（取自行数据 id 字段）
        function selectedIds() {
            var ids = [];
            $el.find('tbody .xf-dt-row-check:checked').each(function () {
                var rd = table.row(global.jQuery(this).closest('tr')).data();
                if (rd && rd.id != null) ids.push(rd.id);
            });
            return ids;
        }
        // 刷新操作栏（选中数量 + 全选态）
        function refreshBar() {
            var checks = $el.find('tbody .xf-dt-row-check');
            var n = checks.filter(':checked').length;
            if ($bar.length) {
                $bar.toggleClass('d-none', n === 0);
                $bar.find('.xf-dt-bulk-count b').text(n);
            }
            var $all = $el.find('thead .xf-dt-select-all');
            if ($all.length) {
                $all.prop('checked', checks.length > 0 && n === checks.length);
                $all.prop('indeterminate', n > 0 && n < checks.length);
            }
        }

        fillRows();
        fillHead();

        $el.on('change', 'tbody .xf-dt-row-check', refreshBar);
        $el.on('change', 'thead .xf-dt-select-all', function () {
            var chk = this.checked;
            $el.find('tbody .xf-dt-row-check').prop('checked', chk);
            refreshBar();
        });
        $el.on('draw.dt', function () { fillRows(); fillHead(); refreshBar(); });
        refreshBar();

        if ($bar.length) {
            $bar.on('click', '[data-xf-bulk-action]', function () {
                // 注意：批量按钮位于表格外部的操作栏，须直接包装 this（$el.find(this) 会得到空集）
                var $btn = global.jQuery(this);
                var ids = selectedIds();
                if (! ids.length) {
                    XFAdmin.toast({ body: '请先选择要操作的数据', variant: 'warning' });
                    return;
                }
                var url = String($btn.attr('data-url') || '').replace(/\{ids\}/g, ids.join(','));
                var method = String($btn.attr('data-method') || 'POST').toUpperCase();
                var confirmMsg = $btn.attr('data-confirm');
                // 批量动作名（后端据此分发 domainOp / 状态流转 / 启用停用 / 删除等）
                var actionName = $btn.attr('data-action') || '';
                // data-reload="0" 表示成功后仅本地重绘（attr 返回字符串，避免 .data() 的数字 0 判定歧义）
                var reload = $btn.attr('data-reload') !== '0';
                var run = function () {
                    // 组装完整 payload：dataset（表格容器）+ ids（数组）+ action（批量动作名）
                    var payload = actionName ? { action: actionName } : {};
                    var ds = $el.attr('data-xf-dataset') || $el.closest('[data-xf-dataset]').attr('data-xf-dataset') || '';
                    if (ds) payload.dataset = ds;
                    payload.ids = ids;
                    XFAdmin.request(url, {
                        method: method,
                        silent: false,
                        data: payload
                    }).then(function (res) {
                        if (res.ok) {
                            XFAdmin.toast({ body: (res.data && res.data.message) || '批量操作成功', variant: 'success' });
                            // 服务端模式重新请求，本地模式直接重绘
                            if (reload && table.ajax && typeof table.ajax.url === 'function' && table.ajax.url()) {
                                table.ajax.reload(null, false);
                            } else {
                                table.draw(false);
                            }
                            $el.find('tbody .xf-dt-row-check, thead .xf-dt-select-all').prop('checked', false);
                            refreshBar();
                        }
                    });
                };
                if (confirmMsg) {
                    if (window.confirm(confirmMsg)) run();
                } else {
                    run();
                }
            });
        }
    };

    /* ------------------------------------------------------------------
     * 通用表单弹窗 XFAdmin.formDialog(opts)
     *   opts.title       标题
     *   opts.size        modal 尺寸（默认 lg）
     *   opts.fields      字段数组 [{name,label,type,options,placeholder,required,readonly,disabled,rows,help,on,off,value}]
     *                    type: text|email|number|password|date|datetime|time|color|textarea|select|switch|checkbox|radio|hidden|static
     *   opts.values      初始值对象（如 DataTable 行数据）
     *   opts.submitText  提交按钮文案（默认「保存」）
     *   opts.onSubmit    function(data, done)  done(true) 关闭弹窗 / done(false) 保留弹窗
     * ---------------------------------------------------------------- */
    function formControlHtml(f, values) {
        var name = str(f.name);
        var raw = (f.value !== undefined) ? f.value : (values && values[name] !== undefined && values[name] !== null ? values[name] : '');
        var v = str(raw);
        var type = f.type || 'text';
        var idAttr = 'xf-ff-' + name.replace(/[^\w-]/g, '_');
        var base = ' name="' + escapeHtml(name) + '" id="' + escapeHtml(idAttr) + '"' +
            (f.required ? ' required' : '') + (f.readonly ? ' readonly' : '') + (f.disabled ? ' disabled' : '') +
            (f.placeholder ? ' placeholder="' + escapeHtml(f.placeholder) + '"' : '');
        var control = '';
        if (type === 'hidden') return '<input type="hidden"' + base + ' value="' + escapeHtml(v) + '">';
        if (type === 'static') {
            control = '<input type="text" class="form-control" readonly name="' + escapeHtml(name) + '" value="' + escapeHtml(v) + '">';
        } else if (type === 'textarea') {
            control = '<textarea class="form-control"' + base + ' rows="' + (parseInt(f.rows, 10) || 3) + '">' + escapeHtml(v) + '</textarea>';
        } else if (type === 'select') {
            var opts = f.options || {};
            var pairs = Array.isArray(opts) ? opts.map(function (o) { return [o, o]; }) : Object.keys(opts).map(function (k) { return [k, opts[k]]; });
            var selVals = f.multiple ? str(v).split(',') : [v];
            control = '<select class="form-select"' + base + (f.multiple ? ' multiple' : '') + '>' +
                (f.multiple || f.required ? '' : '<option value="">请选择</option>') +
                pairs.map(function (p) {
                    var selected = selVals.indexOf(str(p[0])) !== -1 ? ' selected' : '';
                    return '<option value="' + escapeHtml(p[0]) + '"' + selected + '>' + escapeHtml(p[1]) + '</option>';
                }).join('') + '</select>';
        } else if (type === 'switch' || type === 'checkbox') {
            var on = f.on !== undefined ? f.on : 1;
            var checked = str(raw) === str(on) || raw === true || raw === 1 || raw === '1' ? ' checked' : '';
            control = '<div class="form-check' + (type === 'switch' ? ' form-switch' : '') + ' mt-1">' +
                '<input class="form-check-input" type="checkbox"' + base + checked + '></div>';
        } else if (type === 'radio') {
            var ropts = f.options || {};
            var rpairs = Array.isArray(ropts) ? ropts.map(function (o) { return [o, o]; }) : Object.keys(ropts).map(function (k) { return [k, ropts[k]]; });
            control = '<div class="mt-1">' + rpairs.map(function (p, i) {
                var checked2 = str(p[0]) === v ? ' checked' : '';
                return '<div class="form-check form-check-inline"><input class="form-check-input" type="radio" name="' + escapeHtml(name) + '" id="' + escapeHtml(idAttr + '-' + i) + '" value="' + escapeHtml(p[0]) + '"' + checked2 + '>' +
                    '<label class="form-check-label" for="' + escapeHtml(idAttr + '-' + i) + '">' + escapeHtml(p[1]) + '</label></div>';
            }).join('') + '</div>';
        } else if (type === 'color') {
            control = '<input type="color" class="form-control form-control-color"' + base + ' value="' + escapeHtml(/^#[0-9a-fA-F]{3,8}$/.test(v) ? v : '#563d7c') + '">';
        } else {
            var inputType = { datetime: 'datetime-local', number: 'number', date: 'date', time: 'time', email: 'email', password: 'password' }[type] || 'text';
            control = '<input type="' + inputType + '" class="form-control"' + base + ' value="' + escapeHtml(v) + '"' +
                (f.min !== undefined ? ' min="' + escapeHtml(f.min) + '"' : '') +
                (f.max !== undefined ? ' max="' + escapeHtml(f.max) + '"' : '') +
                (f.step !== undefined ? ' step="' + escapeHtml(f.step) + '"' : '') + '>';
        }
        return '<div class="mb-3' + (f.col ? ' xf-col' : '') + '">' +
            '<label class="form-label" for="' + escapeHtml(idAttr) + '">' + escapeHtml(f.label || name) +
            (f.required ? ' <span class="text-danger">*</span>' : '') + '</label>' + control +
            (f.help ? '<div class="form-text">' + escapeHtml(f.help) + '</div>' : '') + '</div>';
    }

    XFAdmin.formDialog = function (opts) {
        opts = opts || {};
        if (!global.bootstrap || !global.bootstrap.Modal) return null;
        var fields = opts.fields || [];
        var values = opts.values || {};
        XFAdmin.disposeModal('xf-form-modal');
        var modalEl = document.createElement('div');
        modalEl.id = 'xf-form-modal';
        modalEl.className = 'modal fade';
        modalEl.tabIndex = -1;
        modalEl.innerHTML = '<div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-' + dialogSize(opts.size || 'lg') + '">' +
            '<div class="modal-content"><div class="modal-header"><h5 class="modal-title">' + escapeHtml(opts.title || '编辑') + '</h5>' +
            '<button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>' +
            '<div class="modal-body"><form class="xf-dialog-form" novalidate>' +
            fields.map(function (f) { return formControlHtml(f, values); }).join('') +
            '</form></div>' +
            '<div class="modal-footer">' + (opts.extraFooter || '') +
            '<button type="button" class="btn btn-light" data-bs-dismiss="modal">取消</button>' +
            '<button type="button" class="btn btn-primary xf-form-submit">' + escapeHtml(opts.submitText || '保存') + '</button></div></div></div>';
        document.body.appendChild(modalEl);
        var modal = new global.bootstrap.Modal(modalEl);
        var form = modalEl.querySelector('form');
        var submitBtn = modalEl.querySelector('.xf-form-submit');
        var collect = function () {
            var data = {};
            fields.forEach(function (f) {
                var name = f.name;
                if (!name || f.type === 'static' || f.disabled) return;
                if (f.type === 'switch' || f.type === 'checkbox') {
                    var cb = form.querySelector('[name="' + idSafe(name) + '"]');
                    data[name] = cb && cb.checked ? (f.on !== undefined ? f.on : 1) : (f.off !== undefined ? f.off : 0);
                    return;
                }
                if (f.type === 'radio') {
                    var checked = form.querySelector('[name="' + idSafe(name) + '"]:checked');
                    data[name] = checked ? checked.value : '';
                    return;
                }
                var input = form.querySelector('[name="' + idSafe(name) + '"]');
                if (!input) return;
                data[name] = input.multiple ? Array.from(input.selectedOptions).map(function (o) { return o.value; }) : input.value;
            });
            return data;
        };
        var submit = function () {
            if (!form.checkValidity()) { form.classList.add('was-validated'); form.reportValidity(); return; }
            var data = collect();
            if (typeof opts.onSubmit !== 'function') { modal.hide(); return; }
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>' + escapeHtml(opts.submitText || '保存');
            opts.onSubmit(data, function (close) {
                submitBtn.disabled = false;
                submitBtn.textContent = opts.submitText || '保存';
                if (close !== false) modal.hide();
            });
        };
        submitBtn.addEventListener('click', submit);
        form.addEventListener('submit', function (e) { e.preventDefault(); submit(); });
        modalEl.addEventListener('hidden.bs.modal', function () { modalEl.remove(); });
        modal.show();
        modalEl.addEventListener('shown.bs.modal', function () {
            var first = form.querySelector('input:not([type=hidden]),select,textarea');
            if (first) first.focus();
        }, { once: true });
        modal.el = modalEl; // 供调用方挂载自定义底部按钮等扩展交互
        return modal;
    };

    /**
     * 将字段名安全地嵌入 CSS 属性选择器（转义引号/反斜杠，保留 [] 等合法字符）。
     * 注意：不能剥离字符（如 roles[] → roles 会导致 querySelector 匹配不到而静默丢字段）。
     */
    function idSafe(name) { return String(name).replace(/\\/g, '\\\\').replace(/"/g, '\\"'); }

    /**
     * 行编辑（DataTable actions 的 action=edit 使用，也可独立调用）。
     * cfg 支持两种模式：
     *  1) page 模式（推荐）：cfg.page 为编辑页地址，以弹窗加载服务端编辑页面内容；
     *  2) fields 模式：cfg.fields 为字段配置，前端自动生成表单。
     * 其余字段：url/method/title/size/reload/frame/viewTitle
     */
    XFAdmin.editRow = function (row, cfg, tableEl) {
        row = row || {};
        cfg = cfg || {};
        // 模式一：加载服务端编辑页面（支持完整表单与富交互），以弹窗展示
        if (cfg.page) {
            // 默认以「片段注入」方式加载（继承页面样式 + 表单自动接管）；
            // 仅当显式 frame:true 时才使用 iframe（适合返回完整独立页面的场景）。
            XFAdmin.editPage(cfg.page, {
                title: cfg.title || '编辑',
                size: cfg.size || 'lg',
                frame: cfg.frame === true,
                tableEl: tableEl,
                reload: cfg.reload !== false,
                row: row
            });
            return;
        }
        // 模式二：前端按字段配置自动生成表单
        var fields = cfg.fields;
        if (!fields || !fields.length) {
            // 自动生成表单时复用表格列头中文名作为字段标签
            var meta = (tableEl && tableEl.__xfColMeta) || {};
            fields = [];
            Object.keys(row).forEach(function (k) {
                var v = row[k];
                if (v !== null && typeof v === 'object') return;
                fields.push({ name: k, label: (meta[k] && meta[k].label) || k, type: k === 'id' ? 'static' : 'text' });
            });
        }
        XFAdmin.formDialog({
            title: cfg.title || '编辑',
            size: cfg.size,
            fields: fields,
            values: row,
            submitText: '保存',
            onSubmit: function (data, done) {
                document.dispatchEvent(new CustomEvent('xf:edit-save', { detail: { row: row, data: data, table: tableEl && tableEl.__xfTable } }));
                if (!cfg.url) { done(true); return; }
                XFAdmin.request(cfg.url, { method: cfg.method || 'PUT', data: data }).then(function (res) {
                    if (res.ok) {
                        XFAdmin.toast({ body: (res.data && res.data.message) || '保存成功', variant: 'success' });
                        done(true);
                        if (cfg.reload !== false && tableEl) XFAdmin.reloadTable(tableEl);
                    } else {
                        done(false);
                    }
                });
            }
        });
    };

    /**
     * 页面弹窗（通用底层）：以弹窗形式拉取并展示一个服务端页面。
     * url  页面地址，需返回含 [data-xf-page-content] 的内容片段或完整页面
     * opts { title, size, frame, tableEl, reload, row, onLoaded }
     * 页面内的 <form> 会被自动接管：提交时以 AJAX 方式提交到 form.action（支持 _method 伪方法），
     * 成功后刷新表格并关闭弹窗；422 校验错误回填到对应字段。
     * editPage / createPage 为语义化别名（默认标题不同）。
     */
    XFAdmin.pageDialog = function (url, opts) {
        opts = opts || {};
        if (!global.bootstrap || !global.bootstrap.Modal) return null;
        // 字符串 HTML 片段直接渲染；URL 必须同源，杜绝 iframe src / fetch 被注入外部地址
        if (typeof url === 'string' && url.trim() !== '' && url.trim().charAt(0) !== '<') {
            var dialogUrl = safeRedirect(url);
            if (dialogUrl === '') {
                console.warn('[XFAdmin] pageDialog 拒绝非法地址:', url);
                return null;
            }
            url = dialogUrl;
        }
        XFAdmin.disposeModal('xf-edit-modal');
        var modalEl = document.createElement('div');
        modalEl.id = 'xf-edit-modal';
        modalEl.className = 'modal fade';
        modalEl.tabIndex = -1;
        var sizeCls = opts.size ? (' modal-' + dialogSize(opts.size)) : ' modal-lg';
        var maxBtn = opts.maximizable !== false
            ? '<button type="button" class="btn-close-wrap xf-modal-maximize" title="最大化" aria-label="最大化"><i class="ti ti-arrows-maximize"></i></button>'
            : '';
        modalEl.innerHTML = '<div class="modal-dialog modal-dialog-centered modal-dialog-scrollable' + sizeCls + '">' +
            '<div class="modal-content"><div class="modal-header"><h5 class="modal-title">' + escapeHtml(opts.title || '') + '</h5>' +
            '<div class="xf-modal-header-tools">' + maxBtn +
            '<button type="button" class="btn-close-wrap" data-bs-dismiss="modal" aria-label="关闭"><i class="ti ti-x"></i></button></div></div>' +
            '<div class="modal-body"><div class="xf-page-loading"><span class="spinner-border spinner-border-sm text-primary"></span>' +
            '<span class="ms-2 text-muted">正在加载页面…</span></div></div></div></div>';
        document.body.appendChild(modalEl);
        var modal = new global.bootstrap.Modal(modalEl);
        var body = modalEl.querySelector('.modal-body');
        modal.show();
        // 最大化 / 还原切换
        var maxBtnEl = modalEl.querySelector('.xf-modal-maximize');
        if (maxBtnEl) {
            maxBtnEl.addEventListener('click', function () {
                var on = modalEl.classList.toggle('xf-modal-maximized');
                maxBtnEl.querySelector('i').className = on ? 'ti ti-arrows-minimize' : 'ti ti-arrows-maximize';
                maxBtnEl.setAttribute('title', on ? '还原' : '最大化');
            });
        }
        // 弹窗与父页面交互：记录配置，供 iframe 子页 postMessage 桥（XFAdmin.dialogBridge）
        // 与关闭回调使用；关闭时按需刷新表格/页面，并派发 xf:dialog-closed 事件
        modalEl.__xfOpts = opts;
        modalEl.__xfSavedOk = false;
        modalEl.__xfTableId = (opts.tableEl && (opts.tableEl.id || (opts.tableEl.$ && opts.tableEl.$.id))) || '';
        modalEl.addEventListener('hidden.bs.modal', function () {
            // 仅当编辑页内表单成功提交（savedOk）且配置允许 reload 时才刷新表格/页面，
            // 满足「点击关闭时由父页面决定是否刷新」：纯关闭不刷新，保存成功才刷新。
            var wantReload = !!modalEl.__xfSavedOk && opts.reload !== false;
            var reloaded = false;
            if (wantReload) {
                if (opts.tableEl) { XFAdmin.reloadTable(opts.tableEl); reloaded = true; }
                else if (opts.reloadPage) { global.location.reload(); reloaded = true; }
            }
            if (typeof opts.onClose === 'function') { try { opts.onClose(reloaded); } catch (e) { /* 用户回调异常不影响清理 */ } }
            try {
                document.dispatchEvent(new CustomEvent('xf:dialog-closed', {
                    detail: { url: url, reloaded: reloaded, tableId: modalEl.__xfTableId, saved: !!modalEl.__xfSavedOk }
                }));
            } catch (e) { /* 老浏览器忽略 */ }
            modalEl.remove();
        });

        // iframe 模式：直接内嵌完整页面（子页可调用 XFAdmin.dialogBridge.* 与父页交互）
        if (opts.frame) {
            body.innerHTML = '<iframe class="xf-edit-frame" src="' + escapeHtml(url) + '"></iframe>';
            return modal;
        }
        // 内容模式：拉取页面 HTML，提取主内容注入弹窗
        XFAdmin.request(url, { method: 'GET', raw: true, silent: true }).then(function (res) {
            if (!res.ok) {
                body.innerHTML = '<div class="alert alert-danger m-3 mb-0">页面加载失败（' + (res.status || '?') + '）</div>';
                return;
            }
            var content = extractPageContent(res.raw || '');
            body.innerHTML = content || '<div class="alert alert-warning m-3 mb-0">页面未返回有效内容</div>';
            // 优先由 pageDialog 接管远程表单（携带 modal / tableEl，成功后可关闭弹窗并刷新父表格）
            var form = body.querySelector('form');
            if (form) {
                XFAdmin.handleRemoteForm(form, {
                    tableEl: opts.tableEl,
                    reload: opts.reload !== false,
                    modal: modal
                });
                // 标记已接管，避免下方 scan -> bindRemoteForms 重复绑定导致重复提交
                form.classList.add('xf-remote-form-bound');
                var first = form.querySelector('input:not([type=hidden]),select,textarea');
                if (first) setTimeout(function () { first.focus(); }, 80);
            }
            // 增量初始化弹窗内 xfadmin 组件（树、表格、图表等）与 Bootstrap 增强（tooltip/popover/表单校验）
            try { XFAdmin.scan(body); } catch (e) {}
            if (typeof opts.onLoaded === 'function') opts.onLoaded(body, modal);
        });
        return modal;
    };

    /** 编辑页弹窗（pageDialog 别名，默认标题「编辑」） */
    XFAdmin.editPage = function (url, opts) {
        opts = opts || {};
        if (!opts.title) opts.title = '编辑';
        return XFAdmin.pageDialog(url, opts);
    };

    /** 新建页弹窗（pageDialog 别名，默认标题「新增」） */
    XFAdmin.createPage = function (url, opts) {
        opts = opts || {};
        if (!opts.title) opts.title = '新增';
        return XFAdmin.pageDialog(url, opts);
    };

    /**
     * 声明式页面弹窗触发器：任意元素加 data-xf-page-dialog="url" 即可点击弹窗加载该页面。
     * 可选属性：data-xf-title / data-xf-size(sm|lg|xl|fullscreen，非法值回落 lg) / data-xf-frame(iframe 模式) /
     *          data-xf-table("#表格id"，提交成功后自动刷新) / data-xf-reload="false"
     */
    document.addEventListener('click', function (e) {
        if (!e.target || typeof e.target.closest !== 'function') return;
        var trigger = e.target.closest('[data-xf-page-dialog]');
        if (!trigger) return;
        e.preventDefault();
        var url = trigger.getAttribute('data-xf-page-dialog') || trigger.getAttribute('href');
        if (!url) return;
        var tableSel = trigger.getAttribute('data-xf-table');
        XFAdmin.pageDialog(url, {
            title: trigger.getAttribute('data-xf-title') || trigger.textContent.replace(/\s+/g, ' ').trim(),
            size: trigger.getAttribute('data-xf-size') || 'lg',
            frame: trigger.hasAttribute('data-xf-frame'),
            tableEl: tableSel ? safeQuery(tableSel) : null,
            reload: trigger.getAttribute('data-xf-reload') !== 'false'
        });
    });

    // 从完整页面 HTML 中提取主内容（优先 [data-xf-page-content]，回退 main/.content-page/.card/.container-fluid）
    function extractPageContent(html) {
        try {
            var doc = new DOMParser().parseFromString(html, 'text/html');
            var pick = doc.querySelector('[data-xf-page-content]') || doc.querySelector('main') ||
                doc.querySelector('.content-page') || doc.querySelector('.card') || doc.querySelector('.container-fluid');
            if (pick) return pick.innerHTML;
            // 兜底 1：弹窗内容可能仅是裸 <form>（如 XfAdmin::form 直接输出），取其完整标签
            var form = doc.querySelector('form');
            if (form) return form.outerHTML;
            // 兜底 2：再退回 body 内容
            var bodyEl = doc.querySelector('body');
            return bodyEl ? bodyEl.innerHTML : html;
        } catch (e) { return html; }
    }

    /**
     * 自动接管一个远程表单：拦截提交 -> AJAX 提交 -> 成功刷新/关闭，错误回填。
     * cfg { tableEl, reload, modal }
     */
    XFAdmin.handleRemoteForm = function (form, cfg) {
        cfg = cfg || {};
        if (form.__xfRemoteBound) return; // 幂等守卫：避免重复叠加 submit 监听导致重复提交
        form.__xfRemoteBound = true;
        form.classList.add('xf-remote-form');
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            // 清除上一次校验错误标记
            Array.prototype.forEach.call(form.querySelectorAll('.is-invalid'), function (el) { el.classList.remove('is-invalid'); });
            Array.prototype.forEach.call(form.querySelectorAll('.invalid-feedback.xf-field-error'), function (el) { el.remove(); });
            var action = form.getAttribute('action') || '';
            var spoof = form.querySelector('input[name="_method"]');
            var method = spoof ? spoof.value : (form.getAttribute('method') || 'POST');
            var submitBtn = form.querySelector('button[type="submit"]');
            var savedHtml = submitBtn ? submitBtn.innerHTML : '';
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>保存中…';
            }
            XFAdmin.request(action, { method: method, data: new FormData(form) }).then(function (res) {
                if (submitBtn) { submitBtn.disabled = false; submitBtn.innerHTML = savedHtml; }
                // 派发 success/error 事件，供页面级钩子（如失败后刷新验证码）使用；
                // 与 Form 组件的 xf.form.success/error 契约保持一致，可被通用监听复用。
                try {
                    var evtName = res.ok ? 'xf.form.success' : 'xf.form.error';
                    form.dispatchEvent(new CustomEvent(evtName, { detail: { res: res, form: form }, bubbles: true }));
                } catch (e) {}
                if (res.ok) {
                    // 弹窗模式：维持弹窗关闭 + 父表格刷新决策（不触发整页 url 跳转）
                    if (cfg.modal) {
                        XFAdmin.toast({ body: (res.data && (res.data.message || res.data.msg)) || '保存成功', variant: 'success' });
                        var rootModal = cfg.modal._element;
                        if (rootModal) rootModal.__xfSavedOk = true;
                        cfg.modal.hide();
                    } else {
                        // 整页模式：统一走规范化响应处理（message 提示 / url 跳转 3 秒 / 默认刷新）
                        XFAdmin.handleFormResponse(res, {
                            form: form,
                            noReload: cfg.reload === false || !!cfg.tableEl,
                            onSuccess: function (r) {
                                if (cfg.tableEl) XFAdmin.reloadTable(cfg.tableEl);
                            }
                        });
                    }
                } else if (res.errors) {
                    var firstErr = '';
                    Object.keys(res.errors).forEach(function (k) {
                        var input = safeQuery('[name="' + idSafe(k) + '"]', form);
                        if (input) {
                            input.classList.add('is-invalid');
                            var msg = Array.isArray(res.errors[k]) ? res.errors[k][0] : res.errors[k];
                            firstErr = firstErr || msg;
                            var fb = document.createElement('div');
                            fb.className = 'invalid-feedback xf-field-error';
                            fb.textContent = msg;
                            input.parentNode.insertBefore(fb, input.nextSibling);
                        } else if (!firstErr) {
                            firstErr = Array.isArray(res.errors[k]) ? res.errors[k][0] : res.errors[k];
                        }
                    });
                    XFAdmin.toast({ body: firstErr || ((res.data && (res.data.message || res.data.msg)) || '保存失败'), variant: 'danger' });
                }
            });
        });
    };

    /* 安全移除指定 id 的弹窗并清理残留遮罩。
     * 直接 el.remove() 不会触发 hidden.bs.modal：Bootstrap 的 .modal-backdrop、
     * body.modal-open / overflow:hidden 会永久残留，页面被灰色遮罩盖住且无法点击。 */
    XFAdmin.disposeModal = function (id) {
        var el = document.getElementById(id);
        if (!el) return;
        if (global.bootstrap && global.bootstrap.Modal) {
            var inst = null;
            try { inst = global.bootstrap.Modal.getInstance(el); } catch (e) { inst = null; }
            if (inst) {
                try { inst.dispose(); } catch (e) { /* noop */ }
            }
        }
        el.remove();
        // 已无正在显示的弹窗时，清掉可能残留的遮罩与 body 滚动锁定
        if (!document.querySelector('.modal.show')) {
            Array.prototype.forEach.call(document.querySelectorAll('.modal-backdrop'), function (b) { b.remove(); });
            document.body.classList.remove('modal-open');
            document.body.style.removeProperty('overflow');
            document.body.style.removeProperty('padding-right');
        }
    };

    /* 通用弹窗 */
    XFAdmin.dialog = function (opts) {
        opts = opts || {};
        if (!global.bootstrap || !global.bootstrap.Modal) return;
        XFAdmin.disposeModal('xf-dialog-modal');
        var modalEl = document.createElement('div');
        modalEl.id = 'xf-dialog-modal';
        modalEl.className = 'modal fade';
        modalEl.tabIndex = -1;
        modalEl.innerHTML = '<div class="modal-dialog modal-dialog-centered modal-dialog-scrollable' + (opts.size ? ' modal-' + dialogSize(opts.size) : '') + '">' +
            '<div class="modal-content"><div class="modal-header"><h5 class="modal-title">' + escapeHtml(opts.title || '') + '</h5>' +
            '<button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>' +
            '<div class="modal-body">' + (opts.body || '') + '</div>' +
            (opts.footer ? '<div class="modal-footer">' + opts.footer + '</div>' : '') + '</div></div>';
        document.body.appendChild(modalEl);
        var modal = new global.bootstrap.Modal(modalEl);
        modalEl.addEventListener('hidden.bs.modal', function () { modalEl.remove(); });
        modal.show();
        modalEl.addEventListener('shown.bs.modal', function () {
            var focusable = modalEl.querySelector('input:not([type=hidden]),select,textarea,button.btn-primary,[data-xf-autofocus]');
            if (focusable) focusable.focus();
        }, { once: true });
        return modal;
    };

    /* 开关 / 输入框 变更提交 */
    document.addEventListener('change', function (e) {
        var target = e.target;
        // 状态开关
        if (target.classList && target.classList.contains('xf-cell-switch')) {
            var value = target.checked ? target.getAttribute('data-xf-on') : target.getAttribute('data-xf-off');
            var detail = { el: target, checked: target.checked, value: value, field: target.getAttribute('data-xf-field'), id: target.getAttribute('data-xf-id'), row: rowOf(target) };
            document.dispatchEvent(new CustomEvent('xf:switch', { detail: detail }));
            var url = target.getAttribute('data-xf-url');
            if (!url) return;
            target.disabled = true;
            var payload = {};
            payload[target.getAttribute('data-xf-field') || 'status'] = value;
            payload.id = target.getAttribute('data-xf-id');
            XFAdmin.request(url, { method: 'POST', data: payload }).then(function (res) {
                target.disabled = false;
                if (res.ok) {
                    XFAdmin.toast({ body: (res.data && res.data.message) || '状态已更新', variant: 'success', delay: 1500 });
                } else {
                    target.checked = !target.checked; // 失败回滚
                }
            });
            return;
        }
        // 单元格输入框
        if (target.classList && target.classList.contains('xf-cell-input')) {
            var detail2 = { el: target, value: target.value, field: target.getAttribute('data-xf-field'), id: target.getAttribute('data-xf-id'), row: rowOf(target) };
            document.dispatchEvent(new CustomEvent('xf:cell-input', { detail: detail2 }));
            var url2 = target.getAttribute('data-xf-url');
            if (!url2) return;
            var payload2 = {};
            payload2[target.getAttribute('data-xf-field') || 'value'] = target.value;
            payload2.id = target.getAttribute('data-xf-id');
            XFAdmin.request(url2, { method: 'POST', data: payload2 }).then(function (res) {
                if (res.ok) XFAdmin.toast({ body: (res.data && res.data.message) || '已保存', variant: 'success', delay: 1500 });
            });
            return;
        }
        // 可编辑下拉单元格（select 渲染器）
        if (target.classList && target.classList.contains('xf-cell-select')) {
            var detail3 = { el: target, value: target.value, field: target.getAttribute('data-field'), row: rowOf(target) };
            document.dispatchEvent(new CustomEvent('xf:cell-select', { detail: detail3 }));
            var url3 = target.getAttribute('data-url');
            if (!url3) return;
            var payload3 = {};
            payload3[target.getAttribute('data-field') || 'value'] = target.value;
            target.disabled = true;
            XFAdmin.request(url3, { method: 'POST', data: payload3 }).then(function (res) {
                target.disabled = false;
                if (res.ok) XFAdmin.toast({ body: (res.data && res.data.message) || '已更新', variant: 'success', delay: 1500 });
            });
        }
    });

    /* 单元格事件系统：订阅与分发 */
    // XFAdmin.onCell('handlerName', function(detail){...}) 注册处理器；detail={event,row,el,value,field}
    XFAdmin.cellEventHandlers = {};
    XFAdmin.onCell = function (name, fn) { XFAdmin.cellEventHandlers[name] = fn; return XFAdmin; };
    function fireCellEvent(evtName, e, el) {
        var handler = XFAdmin.cellEventHandlers[evtName];
        if (!handler) return;
        var row = {};
        try { row = JSON.parse(el.getAttribute('data-xf-cell-row') || '{}'); } catch (_) {}
        handler({
            event: e.type, el: el, row: row,
            value: el.getAttribute('data-xf-cell-value'),
            field: el.getAttribute('data-xf-cell-field'),
            originalEvent: e
        });
    }
    document.addEventListener('click', function (e) {
        var el = e.target.closest && e.target.closest('[data-xf-cell-event]');
        if (!el) return;
        var map = {};
        try { map = JSON.parse(el.getAttribute('data-xf-cell-event') || '{}'); } catch (_) {}
        if (map.click) { fireCellEvent(map.click, e, el); }
    });
    document.addEventListener('dblclick', function (e) {
        var el = e.target.closest && e.target.closest('[data-xf-cell-event]');
        if (!el) return;
        var map = {};
        try { map = JSON.parse(el.getAttribute('data-xf-cell-event') || '{}'); } catch (_) {}
        if (map.dblclick) { fireCellEvent(map.dblclick, e, el); }
    });
    /* 单元格 hover：改用 document 级事件委托，而非节点上的布尔「已绑定」标记。
     * 该标记会随节点移除重插（表格重绘）残留，但监听已丢失，导致 hover 再次失效；
     * 委托按当前 DOM 实时判定，天然兼容动态重绘的节点。 */
    var xfHoverEl = null;
    function xfHoverMap(el) {
        var map = {};
        try { map = JSON.parse(el.getAttribute('data-xf-cell-event') || '{}'); } catch (_) {}
        return map;
    }
    document.addEventListener('mouseover', function (e) {
        var el = e.target && e.target.closest && e.target.closest('[data-xf-cell-event]');
        if (!el || el === xfHoverEl) return;
        if (xfHoverEl) {
            var prevMap = xfHoverMap(xfHoverEl);
            if (prevMap.hoverout) fireCellEvent(prevMap.hoverout, e, xfHoverEl);
            xfHoverEl = null;
        }
        var map = xfHoverMap(el);
        if (map.hover) {
            xfHoverEl = el;
            fireCellEvent(map.hover, e, el);
        }
    });
    document.addEventListener('mouseout', function (e) {
        if (!xfHoverEl) return;
        var to = e.relatedTarget;
        // 在同一元素内部（含子元素）移动不算离开
        if (to && xfHoverEl.contains && xfHoverEl.contains(to)) return;
        var el = xfHoverEl;
        xfHoverEl = null;
        var map = xfHoverMap(el);
        if (map.hoverout) fireCellEvent(map.hoverout, e, el);
    });

    /* 单元格复制/JSON 查看（copyBtn / json 渲染器的交互） */
    document.addEventListener('click', function (e) {
        var copyBtn = e.target.closest && e.target.closest('.xf-copy-btn');
        if (copyBtn) {
            var txt = copyBtn.getAttribute('data-copy') || '';
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(txt).then(function () {
                    XFAdmin.toast({ body: '已复制', variant: 'success', delay: 1200 });
                });
            }
            return;
        }
        var jsonBtn = e.target.closest && e.target.closest('.xf-json-toggle');
        if (jsonBtn) {
            var raw = jsonBtn.getAttribute('data-json') || '{}';
            XFAdmin.dialog({ title: 'JSON 数据', size: 'lg', body: '<pre class="mb-0 xf-json-view">' + escapeHtml(raw) + '</pre>' });
        }
    });

    // ---------- 静态交互表格（对标 INSPINIA custom-table.js 的 data-table-* 体系） ----------
    // 用于 Orders / Customers / Clients 等"静态数据 + 前端交互"表格：
    //   搜索 [data-xftable-search]、下拉筛选 [data-xftable-filter=行data键]、
    //   每页条数 [data-xftable-pagesize]、全选 [data-xftable-check-all]、
    //   批量删除 [data-xftable-delete]、单行删除 [data-xftable-delete-row]、
    //   分页容器 [data-xftable-pagination] 与统计 [data-xftable-info]。
    // 服务端大数据量场景请使用 DataTable 组件（ajax + server_side + filter_bar）。
    XFAdmin.register('xftable', function (root, config) {
        config = config || {};
        var table = root.querySelector('table');
        if (!table || !table.tBodies.length) return;
        var tbody = table.tBodies[0];
        var pageSize = parseInt(config.pageSize, 10) || 10;
        var page = 1;
        var q = '';
        var filters = {}; // { data键: 值 }

        function allRows() { return Array.prototype.slice.call(tbody.rows); }

        // 行是否命中当前 搜索词 + 全部筛选条件
        function match(tr) {
            if (q && (tr.textContent || '').toLowerCase().indexOf(q) === -1) return false;
            for (var k in filters) {
                if (filters[k] && (tr.getAttribute('data-' + k) || '') !== filters[k]) return false;
            }
            return true;
        }

        function render() {
            var rows = allRows();
            var hits = rows.filter(match);
            var pages = Math.max(1, Math.ceil(hits.length / pageSize));
            if (page > pages) page = pages;
            var start = (page - 1) * pageSize;
            rows.forEach(function (tr) { tr.style.display = 'none'; });
            hits.slice(start, start + pageSize).forEach(function (tr) { tr.style.display = ''; });
            // 统计信息（如"显示 1-10 / 共 23 条"）
            var info = root.querySelector('[data-xftable-info]');
            if (info) {
                info.textContent = hits.length
                    ? '显示 ' + (start + 1) + '-' + Math.min(start + pageSize, hits.length) + ' 条，共 ' + hits.length + ' 条'
                    : '无匹配数据';
            }
            // 分页按钮
            var pg = root.querySelector('[data-xftable-pagination]');
            if (pg) {
                var h = '<ul class="pagination pagination-boxed mb-0 justify-content-end">';
                h += '<li class="page-item' + (page <= 1 ? ' disabled' : '') + '"><a class="page-link" href="#" data-pg="prev"><i class="ti ti-chevron-left"></i></a></li>';
                for (var i = 1; i <= pages; i++) {
                    if (pages > 7 && i > 2 && i < pages - 1 && Math.abs(i - page) > 1) {
                        if (i === 3 || i === pages - 2) h += '<li class="page-item disabled"><span class="page-link">…</span></li>';
                        continue;
                    }
                    h += '<li class="page-item' + (i === page ? ' active' : '') + '"><a class="page-link" href="#" data-pg="' + i + '">' + i + '</a></li>';
                }
                h += '<li class="page-item' + (page >= pages ? ' disabled' : '') + '"><a class="page-link" href="#" data-pg="next"><i class="ti ti-chevron-right"></i></a></li></ul>';
                pg.innerHTML = h;
            }
            syncCheckAll();
        }

        // 全选框与行勾选状态同步（只作用于当前可见行）
        function visChecks() {
            return allRows().filter(function (tr) { return tr.style.display !== 'none'; })
                .map(function (tr) { return tr.querySelector('input[type="checkbox"]'); })
                .filter(Boolean);
        }
        function syncCheckAll() {
            var all = root.querySelector('[data-xftable-check-all]');
            if (!all) return;
            var cs = visChecks();
            all.checked = cs.length > 0 && cs.every(function (c) { return c.checked; });
        }

        // 事件委托：分页 / 全选 / 行选 / 删除
        root.addEventListener('click', function (e) {
            var a = e.target.closest('[data-pg]');
            if (a) {
                e.preventDefault();
                var v = a.getAttribute('data-pg');
                if (v === 'prev') page = Math.max(1, page - 1);
                else if (v === 'next') page = page + 1;
                else page = parseInt(v, 10) || 1;
                render();
                return;
            }
            var del = e.target.closest('[data-xftable-delete-row]');
            if (del) {
                e.preventDefault();
                var tr = del.closest('tr');
                if (tr) { tr.remove(); render(); }
                return;
            }
            var bulk = e.target.closest('[data-xftable-delete]');
            if (bulk) {
                e.preventDefault();
                allRows().forEach(function (tr) {
                    var c = tr.querySelector('input[type="checkbox"]');
                    if (c && c.checked) tr.remove();
                });
                render();
            }
        });
        root.addEventListener('change', function (e) {
            if (e.target.matches('[data-xftable-check-all]')) {
                visChecks().forEach(function (c) { c.checked = e.target.checked; });
                return;
            }
            if (e.target.matches('[data-xftable-filter]')) {
                filters[e.target.getAttribute('data-xftable-filter')] = e.target.value;
                page = 1;
                render();
                return;
            }
            if (e.target.matches('[data-xftable-pagesize]')) {
                pageSize = parseInt(e.target.value, 10) || pageSize;
                page = 1;
                render();
                return;
            }
            if (e.target.type === 'checkbox') syncCheckAll();
        });
        var si = root.querySelector('[data-xftable-search]');
        if (si) {
            var t = null;
            si.addEventListener('input', function () {
                clearTimeout(t);
                t = setTimeout(function () { q = si.value.trim().toLowerCase(); page = 1; render(); }, 200);
            });
        }
        render();
    });

    // ---------- 图表 ----------
    // 暗色主题跟随：图表实例登记到全局数组，监听 <html data-bs-theme> 变化后统一重绘。
    // 无论主题由 INSPINIA app.js 还是本包切换，都能捕获（不依赖任何自定义事件）。
    window.__xfApex = window.__xfApex || [];
    window.__xfEchartsMeta = window.__xfEchartsMeta || [];
    window.__xfApexSpecial = window.__xfApexSpecial || [];
    function xfCurrentThemeMode() {
        return document.documentElement.getAttribute('data-bs-theme') === 'dark' ? 'dark' : 'light';
    }
    // __xfEcharts 是 __xfEchartsMeta 的实例镜像：任何增删 / 主题重建后都从 meta 重建，
    // 保证 resize 不遍历已 dispose 的旧实例，destroy 与主题切换共用同一真相源。
    function xfSyncEchartsInstances() {
        window.__xfEcharts = (window.__xfEchartsMeta || []).map(function (m) {
            return m ? m.inst : null;
        });
    }
    window.__xfApplyChartTheme = function (mode) {
        mode = mode || xfCurrentThemeMode();
        // 顺带剔除所在节点已被移除的实例：数组此前只 push 不清理，
        // 长会话下会无限增长并对已销毁图表反复调用 updateOptions/dispose
        if (Array.isArray(window.__xfApex)) {
            window.__xfApex = window.__xfApex.filter(function (c) {
                return !(c && c.el && c.el.isConnected === false);
            });
        }
        if (Array.isArray(window.__xfEchartsMeta)) {
            window.__xfEchartsMeta = window.__xfEchartsMeta.filter(function (m) {
                return !(m && m.el && m.el.isConnected === false);
            });
        }
        xfSyncEchartsInstances();
        // ApexCharts：updateOptions 热切换主题无需重建
        (window.__xfApex || []).forEach(function (c) {
            try { c.updateOptions({ theme: { mode: mode } }, false, false); } catch (e) {}
        });
        // ECharts：theme 在 init 时固定，需 dispose + 重建
        (window.__xfEchartsMeta || []).forEach(function (m) {
            try {
                if (global.echarts && m.el) {
                    // 优先 dispose 当前活跃实例；旧登记数据无 inst 时回退按容器 dispose
                    if (m.inst && typeof m.inst.dispose === 'function') m.inst.dispose();
                    else global.echarts.dispose(m.el);
                    var t = mode === 'dark' ? 'dark' : (m.forceTheme || null);
                    var inst = global.echarts.init(m.el, t);
                    inst.setOption(m.option || {});
                    // 新实例写回 meta（真相源）后再统一同步镜像，resize 才会跟随新实例
                    m.inst = inst;
                }
            } catch (e) {}
        });
        xfSyncEchartsInstances();
        // ApexTree / ApexSankey 等专用插件：init 时读主题，热切换需重建
        (window.__xfApexSpecial || []).forEach(function (m) {
            try { if (m.rebuild) m.rebuild(mode); } catch (e) {}
        });
    };
    // 全局监听主题属性变化（一次性绑定）
    if (!window.__xfThemeObserverBound) {
        window.__xfThemeObserverBound = 1;
        var xfThemeObserver = new MutationObserver(function (mutations) {
            mutations.forEach(function (mu) {
                if (mu.attributeName === 'data-bs-theme') {
                    window.__xfApplyChartTheme();
                }
            });
        });
        xfThemeObserver.observe(document.documentElement, { attributes: true, attributeFilter: ['data-bs-theme'] });
    }

    // DIY 编辑器内图表/地图以静态占位呈现（避免舞台反复重渲染导致异步图表节点被替换而永不显示）；
    // 真实渲染在「预览/导出页」进行（其 XF.scan 会临时置 window.__xfDiyEdit=false）。
    function xfDiyChartPlaceholder(el, label, h) {
        h = (typeof h === 'number') ? h : 320;
        el.style.minHeight = h + 'px';
        el.innerHTML = '<div class="xf-diy-chart-ph">'
            + '<div class="xf-diy-chart-ph-ic"><i class="ti ti-chart-bar"></i></div>'
            + '<div class="xf-diy-chart-ph-t">' + (label || '图表') + '</div>'
            + '<div class="xf-diy-chart-ph-s">预览中查看真实渲染效果</div>'
            + '</div>';
    }
    XFAdmin.register('apexchart', function (el, options) {
        if (!global.ApexCharts) return;
        if (window.__xfDiyEdit) { xfDiyChartPlaceholder(el, '图表预览', (options && options.chart && options.chart.height) || 350); return; }
        options = options || {};
        // 未显式指定主题时，跟随当前 data-bs-theme
        if (!options.theme) {
            // 深拷贝可能失败（含不可序列化值/循环引用），失败时退回浅拷贝，避免整个图表初始化中断
            try {
                options = JSON.parse(JSON.stringify(options));
            } catch (e) {
                options = Object.assign({}, options);
            }
            options.theme = { mode: xfCurrentThemeMode() };
        }
        var chart = new global.ApexCharts(el, options);
        // render() 返回 Promise；在 DIY 等会频繁重渲染（节点被替换）的场景下，
        // Promise 内部可能抛 "Element not found"。捕获之，避免未处理拒绝刷屏报错
        // （节点被替换的图表在预览/导出页一次性渲染时仍正常显示）。
        try {
            var __r = chart.render();
            if (__r && typeof __r.catch === 'function') { __r.catch(function () {}); }
        } catch (e) {}
        window.__xfApex.push(chart);
        // 响应式：监听窗口 resize，调用 chart.resize() 适应容器宽度变化
        // 使用防抖避免频繁调用，与 ECharts 一致
        if (!window.__xfApexResizeBound) {
            window.__xfApexResizeBound = 1;
            var apexResizeTimer = null;
            window.addEventListener('resize', function () {
                if (apexResizeTimer) clearTimeout(apexResizeTimer);
                apexResizeTimer = setTimeout(function () {
                    // 顺带回收已脱离 DOM 的实例，防止 AJAX 局部刷新后 __xfApex 无限增长
                    var alive = [];
                    (window.__xfApex || []).forEach(function (c) {
                        if (!c || !c.el || !c.el.isConnected) {
                            try { if (c) c.destroy(); } catch (e) {}
                            return;
                        }
                        alive.push(c);
                        try { c.resize(); } catch (e) {}
                    });
                    window.__xfApex = alive;
                }, 150);
            });
        }
        return chart;
    }, function (el, chart) {
        // 销毁时同步摘除全局登记，避免 resize 继续持有已销毁图表
        if (chart && typeof chart.destroy === 'function') {
            try { chart.destroy(); } catch (e) {}
        }
        if (Array.isArray(window.__xfApex)) {
            window.__xfApex = window.__xfApex.filter(function (c) { return c !== chart; });
        }
    });

    XFAdmin.register('echart', function (el, config) {
        if (!global.echarts) return;
        if (window.__xfDiyEdit) { xfDiyChartPlaceholder(el, '图表预览', (config && config.options && config.options.height) || 350); return; }
        config = config || {};
        // 主题：PHP 显式传 theme 则强制使用该名；否则跟随当前 data-bs-theme（dark 用内置 'dark'）
        var forceTheme = config.theme || null;
        var initTheme = forceTheme || (xfCurrentThemeMode() === 'dark' ? 'dark' : null);
        var option = config.options || {};
        var chart = global.echarts.init(el, initTheme);
        chart.setOption(option);
        // 隐藏 Tab / 未布局容器内初始化时，ECharts 会回退为 100×100 并写入内联样式覆盖 CSS。
        // 以图表元素自身的内容宽高为准（而非父容器 border-box，后者含 padding 会导致横向溢出），
        // 并仅在尺寸变化时 resize，避免 ResizeObserver 自触发循环。
        var lastW = 0, lastH = 0;
        var resizeChart = function () {
            try {
                var w = el.clientWidth;
                var h = el.clientHeight;
                if (w > 0 && h > 0) {
                    if (w === lastW && h === lastH) return;
                    lastW = w;
                    lastH = h;
                    chart.resize({ width: Math.floor(w), height: Math.floor(h) });
                } else {
                    chart.resize();
                }
            } catch (e) { /* noop */ }
        };
        global.requestAnimationFrame(resizeChart);
        setTimeout(resizeChart, 60);
        if (global.ResizeObserver && el.parentElement) {
            el.__xfEchartRO = new global.ResizeObserver(resizeChart);
            el.__xfEchartRO.observe(el.parentElement);
        }
        // 登记实例用于主题热切换重建：inst 存于 meta 作为真相源，
        // __xfEcharts 镜像由 xfSyncEchartsInstances() 统一重建，避免两处实例不一致。
        window.__xfEchartsMeta.push({ el: el, option: option, forceTheme: forceTheme, inst: chart });
        xfSyncEchartsInstances();
        if (!window.__xfEchartResizeBound) {
            window.__xfEchartResizeBound = 1;
            window.addEventListener('resize', function () {
                (window.__xfEcharts || []).forEach(function (c) { try { c.resize(); } catch (e) {} });
            });
        }
        return chart;
    }, function (el, inst) {
        // 销毁同样基于 meta 真相源：摘除登记并重建镜像，resize 不再持有已销毁实例
        if (Array.isArray(window.__xfEchartsMeta)) {
            window.__xfEchartsMeta = window.__xfEchartsMeta.filter(function (m) { return !m || m.el !== el; });
        }
        xfSyncEchartsInstances();
        if (el.__xfEchartRO) { try { el.__xfEchartRO.disconnect(); } catch (e) { /* noop */ } el.__xfEchartRO = null; }
        try { if (inst && typeof inst.dispose === 'function') inst.dispose(); } catch (e) { /* noop */ }
    });

    XFAdmin.register('vectormap', function (el, config) {
        if (!global.jsVectorMap) return;
        if (window.__xfDiyEdit) { xfDiyChartPlaceholder(el, '地图预览', 360); return; }
        config.selector = '#' + el.id;
        return new global.jsVectorMap(config);
    });

    // ---------- 表单增强 ----------
    XFAdmin.register('choices', function (el, config) {
        if (!global.Choices) return;
        return new global.Choices(el, Object.assign({
            removeItemButton: el.multiple,
            allowHTML: false,
            searchEnabled: true,
            itemSelectText: ''
        }, config));
    });

    XFAdmin.register('select2', function (el, config) {
        if (!global.jQuery || !global.jQuery.fn.select2) { xfWarnMissingDep('select2'); return; }
        return global.jQuery(el).select2(Object.assign({ width: '100%' }, config));
    });

    XFAdmin.register('daterangepicker', function (el, config) {
        if (!global.jQuery || !global.jQuery.fn.daterangepicker) { xfWarnMissingDep('daterangepicker'); return; }
        // 中文本地化（moment 存在时同步切换 zh-cn，周一为一周首日）
        if (global.moment && typeof global.moment.locale === 'function') {
            try { global.moment.locale('zh-cn'); } catch (e) { /* 语言包缺失时忽略 */ }
        }
        var zhLocale = {
            applyLabel: '确定', cancelLabel: '取消', fromLabel: '从', toLabel: '到',
            customRangeLabel: '自定义范围', weekLabel: '周', firstDay: 1,
            daysOfWeek: ['日', '一', '二', '三', '四', '五', '六'],
            monthNames: ['一月', '二月', '三月', '四月', '五月', '六月', '七月', '八月', '九月', '十月', '十一月', '十二月']
        };
        var opts = Object.assign({}, config);
        opts.locale = Object.assign({}, zhLocale, config.locale || {});
        if (opts.xfRanges && global.moment) {
            var m = global.moment;
            opts.ranges = {
                '今天': [m(), m()],
                '昨天': [m().subtract(1, 'days'), m().subtract(1, 'days')],
                '最近7天': [m().subtract(6, 'days'), m()],
                '最近30天': [m().subtract(29, 'days'), m()],
                '本月': [m().startOf('month'), m().endOf('month')],
                '上月': [m().subtract(1, 'month').startOf('month'), m().subtract(1, 'month').endOf('month')]
            };
        }
        delete opts.xfRanges;
        return global.jQuery(el).daterangepicker(opts);
    });

    XFAdmin.register('slider', function (el, config) {
        if (!global.noUiSlider) return;
        var inputName = config.input;
        delete config.input;
        global.noUiSlider.create(el, config);
        if (inputName) {
            var input = (el.parentElement ? el.parentElement.querySelector('input[name="' + inputName + '"]') : null) ||
                document.querySelector('input[name="' + inputName + '"]');
            if (input) {
                el.noUiSlider.on('update', function (values) {
                    input.value = values.map(function (v) { return parseFloat(v); }).join(',');
                });
            }
        }
        return el.noUiSlider;
    });

    XFAdmin.register('quill', function (el, config) {
        if (!global.Quill) return;
        var quill = new global.Quill(el, {
            theme: config.theme || 'snow',
            modules: config.modules || {
                toolbar: [
                    [{ header: [1, 2, 3, false] }],
                    ['bold', 'italic', 'underline', 'strike'],
                    [{ color: [] }, { background: [] }],
                    [{ list: 'ordered' }, { list: 'bullet' }],
                    [{ align: [] }],
                    ['link', 'image', 'code-block'],
                    ['clean']
                ]
            },
            placeholder: config.placeholder || ''
        });
        if (config.input) {
            var input = el.parentElement.querySelector('input[name="' + config.input + '"]');
            if (input) {
                quill.on('text-change', function () {
                    input.value = el.querySelector('.ql-editor').innerHTML;
                });
            }
        }
        return quill;
    });

    XFAdmin.register('summernote', function (el, config) {
        if (!global.jQuery || !global.jQuery.fn.summernote) { xfWarnMissingDep('summernote'); return; }
        return global.jQuery(el).summernote(Object.assign({ height: config.height || 260 }, config.options || {}));
    });

    XFAdmin.register('dropzone', function (el, config) {
        if (!global.Dropzone) return;
        global.Dropzone.autoDiscover = false;
        return new global.Dropzone(el, Object.assign({ url: config.url || '/' }, config));
    });

    XFAdmin.register('filepond', function (el, config) {
        if (!global.FilePond) return;
        ['FilePondPluginImagePreview', 'FilePondPluginFileEncode', 'FilePondPluginFileValidateSize', 'FilePondPluginImageExifOrientation'].forEach(function (p) {
            if (global[p]) { try { global.FilePond.registerPlugin(global[p]); } catch (e) { /* 已注册 */ } }
        });
        return global.FilePond.create(el, config);
    });

    XFAdmin.register('pickr', function (el, config) {
        if (!global.Pickr) return;
        var inputName = config.input;
        delete config.input;
        var pickr = global.Pickr.create(Object.assign({
            el: el,
            theme: config.theme || 'classic',
            default: config.default || '#3e60d5',
            components: {
                preview: true, opacity: true, hue: true,
                interaction: { hex: true, rgba: true, input: true, save: true }
            }
        }, config));
        if (inputName) {
            pickr.on('save', function (color) {
                var input = document.querySelector('input[name="' + inputName + '"]');
                if (input && color) input.value = color.toHEXA().toString();
                pickr.hide();
            });
        }
        return pickr;
    });

    XFAdmin.register('inputmask', function (el, config) {
        if (!global.Inputmask) return;
        // 透传整个配置：既支持 {mask:'9999-99-99'}，也支持 Inputmask 的 alias 形式
        // （{alias:'email'}/{alias:'currency'}/{alias:'ip'} 等）
        return global.Inputmask(Object.assign({}, config)).mask(el);
    });

    /* 最大字符数计数器：为带 maxlength 的输入框显示「已输入/上限」徽标。
     * 配置：alwaysShow（常驻显示，默认聚焦时显示）、warningClass（临近上限类名）、
     *       limitReachedClass（达到上限类名）。原生 maxlength 属性始终兜底限制输入。 */
    XFAdmin.register('fmMaxlength', function (el, config) {
        if (!el || !el.getAttribute) return;
        var max = parseInt(el.getAttribute('maxlength'), 10);
        if (!max || max <= 0) return;
        config = config || {};
        var alwaysShow = !!config.alwaysShow;
        var warningClass = config.warningClass || 'badge text-bg-warning';
        var limitReachedClass = config.limitReachedClass || 'badge text-bg-danger';
        var counter = document.createElement('div');
        counter.className = 'xf-maxlength-counter form-text text-end';
        counter.style.display = alwaysShow ? '' : 'none';
        if (el.parentNode) el.parentNode.insertBefore(counter, el.nextSibling);
        function update() {
            var len = (el.value || '').length;
            var remaining = max - len;
            counter.textContent = len + ' / ' + max;
            counter.className = 'xf-maxlength-counter form-text text-end '
                + (remaining <= 0 ? limitReachedClass : (remaining <= Math.max(1, Math.floor(max * 0.1)) ? warningClass : 'text-muted'));
        }
        el.addEventListener('focus', function () { counter.style.display = ''; update(); });
        el.addEventListener('blur', function () { if (!alwaysShow) counter.style.display = 'none'; });
        el.addEventListener('input', update);
        update();
        return { update: update };
    });

    /* 加载/忙碌按钮（LoadingButton 组件）：点击后禁用按钮并显示 spinner，防止重复提交。
     * 配置：driver=spinner|ladda（Ladda 插件可用时优先，缺失自动降级为内置 spinner）、
     *       restoreMs（>0 时 N 毫秒后自动恢复，便于演示/无后端场景）。
     * 句柄：XFAdmin.get(el) 返回 {start, stop}，供 XHR/fetch 提交结束后手动恢复。 */
    XFAdmin.register('loading-btn', function (el, config) {
        if (!el || el.tagName !== 'BUTTON') return;
        config = config || {};
        var driver = el.getAttribute('data-driver') || config.driver || 'spinner';
        var spin = el.querySelector('.xf-lbtn-spinner');
        var ladda = null;
        if (driver === 'ladda' && global.Ladda) {
            try { ladda = global.Ladda.create(el); } catch (e) { ladda = null; }
        }
        function start() {
            if (el.disabled) return;
            el.disabled = true;
            if (ladda) ladda.start();
            else if (spin) spin.classList.remove('d-none');
        }
        function stop() {
            el.disabled = false;
            if (ladda) ladda.stop();
            else if (spin) spin.classList.add('d-none');
        }
        el.addEventListener('click', function () {
            start();
            var ms = parseInt(config.restoreMs || el.getAttribute('data-restore') || '0', 10);
            if (ms > 0) setTimeout(stop, ms);
            el.dispatchEvent(new CustomEvent('xf.loading.start', { bubbles: true }));
        });
        return { start: start, stop: stop };
    });

    /* ------------------------------------------------------------------
     * 指标可视化与辅助控件初始化器（零插件依赖，全部原生 DOM API）
     * ---------------------------------------------------------------- */

    /**
     * 轻量复制（供 secretText / terminal 共用，不依赖 ClipboardJS）。
     *
     * 优先 navigator.clipboard（仅 https / localhost 可用），失败或环境不支持时
     * 降级为 document.execCommand('copy')：老浏览器与 http 环境下仍能复制。
     *
     * @param {string}      text 要复制的纯文本
     * @param {HTMLElement} btn  触发按钮（成功后短暂改为勾选图标作为反馈）
     */
    function xfCopyText(text, btn) {
        var done = function () {
            if (btn) {
                var original = btn.innerHTML;
                btn.innerHTML = '<i class="ti ti-check"></i>';
                setTimeout(function () { btn.innerHTML = original; }, 1500);
            }
            if (XFAdmin.toast) XFAdmin.toast({ body: '已复制到剪贴板', variant: 'success' });
        };
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).then(done, function () { xfCopyFallback(text, done); });
            return;
        }
        xfCopyFallback(text, done);
    }

    /** execCommand 降级实现：临时 textarea 选中后复制，用完立即移除 */
    function xfCopyFallback(text, done) {
        var area = document.createElement('textarea');
        area.value = text;
        area.setAttribute('readonly', 'readonly');
        area.style.position = 'fixed';
        area.style.top = '-1000px';
        document.body.appendChild(area);
        area.select();
        try {
            if (document.execCommand('copy')) done();
        } catch (e) {
            console.warn('[XfAdmin] 复制失败（浏览器不允许自动复制）', e);
        }
        document.body.removeChild(area);
    }

    /* 分段控件（SegmentedControl）：按选中 radio 的 data-xf-target 切换面板。
     * DOM 约定：容器 data-xf="segmented"，cfg.scope 为面板容器选择器（空 = 整页查找），
     * 面板元素带 data-xf-segmented-panel 且 id 与 target 选择器匹配。 */
    XFAdmin.register('segmented', function (el, cfg) {
        var radios = el.querySelectorAll('input[type="radio"][data-xf-target]');
        if (!radios.length) return;

        var scope = (cfg && cfg.scope) ? document.querySelector(cfg.scope) : document;
        if (!scope) return;

        // 显示目标面板、隐藏同组其余面板；选择器非法（如用户传了怪字符串）时静默跳过
        function showPanel(target) {
            var panels = scope.querySelectorAll('[data-xf-segmented-panel]');
            for (var i = 0; i < panels.length; i++) {
                panels[i].hidden = true;
            }
            if (!target) return;
            try {
                var panel = scope.querySelector(target);
                if (panel) panel.hidden = false;
            } catch (e) {
                console.warn('[XfAdmin] segmented 的 target 选择器非法: ' + target, e);
            }
        }

        Array.prototype.forEach.call(radios, function (radio) {
            radio.addEventListener('change', function () {
                if (this.checked) showPanel(this.getAttribute('data-xf-target'));
            });
        });

        // 初态同步：服务端已把默认项设为 checked，这里立刻让对应面板可见
        Array.prototype.forEach.call(radios, function (radio) {
            if (radio.checked) showPanel(radio.getAttribute('data-xf-target'));
        });
    });

    /* 敏感信息展示（SecretText）：眼睛按钮切换打码/明文，复制按钮复制明文。 */
    XFAdmin.register('secret', function (el, cfg) {
        cfg = cfg || {};
        var valueEl = el.querySelector('[data-xf-secret-value]');
        var toggle = el.querySelector('[data-xf-secret-toggle]');
        var copyBtn = el.querySelector('[data-xf-secret-copy]');
        var masked = cfg.masked || '';
        var real = cfg.value || '';
        var revealed = !!cfg.revealed;

        function render() {
            if (valueEl) valueEl.textContent = revealed ? real : masked;
            if (!toggle) return;
            toggle.setAttribute('aria-pressed', revealed ? 'true' : 'false');
            toggle.setAttribute('aria-label', revealed ? '隐藏内容' : '显示内容');
            toggle.setAttribute('title', revealed ? '隐藏内容' : '显示内容');
            var icon = toggle.querySelector('i');
            if (icon) icon.className = 'ti ' + (revealed ? 'ti-eye-off' : 'ti-eye');
        }

        if (toggle) {
            toggle.addEventListener('click', function () {
                revealed = !revealed;
                render();
            });
        }
        if (copyBtn) {
            copyBtn.addEventListener('click', function () {
                // 复制的是明文：用户点复制就是明确要拿到真实值，不受当前打码状态影响
                xfCopyText(real, copyBtn);
            });
        }
        render();
        return { destroy: function () { /* 无定时器与全局监听，无需额外清理 */ } };
    });

    /* 终端窗口（Terminal）：复制整段终端内容（服务端已把纯文本挂在 cfg.text）。 */
    XFAdmin.register('terminal', function (el, cfg) {
        var btn = el.querySelector('[data-xf-terminal-copy]');
        if (!btn) return;
        btn.addEventListener('click', function () {
            xfCopyText((cfg && cfg.text) || '', btn);
        });
    });

    /* 前后对比滑块（CompareSlider）：range 的当前值驱动 --xf-compare-pos 变量，
     * 顶层图用 clip-path 裁切、分界线用 left 定位，两者都只读这一个变量。 */
    XFAdmin.register('compare', function (el, cfg) {
        var range = el.querySelector('[data-xf-compare-range]');
        if (!range) return;

        function sync() {
            var value = parseFloat(range.value);
            if (isNaN(value)) value = (cfg && cfg.start) || 50;
            el.style.setProperty('--xf-compare-pos', value + '%');
            range.setAttribute('aria-valuetext', Math.round(value) + '%');
        }

        range.addEventListener('input', sync);
        sync();
        return { destroy: function () { range.removeEventListener('input', sync); } };
    });

    /* 数量步进器（QuantityStepper 组件）：−/+ 按钮按 step 调整，遵守 min/max，手动输入即 clamp。
     * DOM 约定：容器 data-min/data-max/data-step，.xf-qty-dec 减、.xf-qty-inc 加、.xf-qty-input 输入框。 */
    XFAdmin.register('qtyStepper', function (el) {
        var input = el.querySelector('.xf-qty-input');
        if (!input) return;
        var min = parseFloat(el.getAttribute('data-min'));
        var max = parseFloat(el.getAttribute('data-max'));
        var step = parseFloat(el.getAttribute('data-step'));
        if (isNaN(min)) min = null;
        if (isNaN(max)) max = null;
        if (isNaN(step) || step <= 0) step = 1;
        function clamp(v) {
            if (isNaN(v)) v = 0;
            if (min !== null && v < min) v = min;
            if (max !== null && v > max) v = max;
            return v;
        }
        function setVal(v, fire) {
            v = clamp(v);
            if (String(v) !== input.value) {
                input.value = v;
                if (fire !== false) input.dispatchEvent(new Event('input', { bubbles: true }));
            }
        }
        var dec = el.querySelector('.xf-qty-dec');
        var inc = el.querySelector('.xf-qty-inc');
        if (dec) dec.addEventListener('click', function () { setVal(parseFloat(input.value || '0') - step); });
        if (inc) inc.addEventListener('click', function () { setVal(parseFloat(input.value || '0') + step); });
        input.addEventListener('change', function () { setVal(parseFloat(input.value || '0')); });
        // 输入过滤：仅保留数字/小数点/负号（min 通常 >= 0，负号兼容温度等负值场景）
        input.addEventListener('input', function () {
            var v = (input.value || '').replace(/[^\d.\-]/g, '');
            if (v !== input.value) input.value = v;
        });
        setVal(parseFloat(input.value || '0'), false);
        return { set: setVal };
    });

    /* 打印按钮（InvoicePrintButton 组件）：默认触发整页打印；
     * 配置 target（CSS 选择器）存在时仅打印目标区域——将页面样式复制进隐藏 iframe 后打印，打印完成自动清理。 */
    XFAdmin.register('print', function (el, config) {
        el.addEventListener('click', function () {
            var sel = (config && config.target) || el.getAttribute('data-xf-target') || '';
            var target = null;
            if (sel) {
                try { target = document.querySelector(sel); } catch (e) { target = null; }
            }
            if (!target) { global.print(); return; }
            // 隐藏 iframe：隔离打印区域并继承页面样式（about:blank iframe 的 baseURI 继承父文档，相对路径可用）
            var frame = document.createElement('iframe');
            frame.setAttribute('aria-hidden', 'true');
            frame.style.cssText = 'position:fixed;width:0;height:0;border:0;visibility:hidden;';
            document.body.appendChild(frame);
            var printed = false;
            function doPrint() {
                if (printed) return;
                printed = true;
                try { frame.contentWindow.focus(); frame.contentWindow.print(); } catch (e) { global.print(); }
                setTimeout(function () { if (frame.parentNode) frame.parentNode.removeChild(frame); }, 800);
            }
            try {
                var doc = frame.contentWindow.document;
                var head = '';
                document.querySelectorAll('link[rel="stylesheet"], style').forEach(function (s) { head += s.outerHTML; });
                doc.open();
                doc.write('<!DOCTYPE html><html><head><meta charset="utf-8">' + head + '</head><body>' + target.innerHTML + '</body></html>');
                doc.close();
                frame.onload = doPrint;
                setTimeout(doPrint, 400); // doc.write 的同步文档 onload 可能不触发，兜底（printed 去重）
            } catch (e) {
                if (frame.parentNode) frame.parentNode.removeChild(frame);
                global.print();
            }
        });
    });

    XFAdmin.register('tagify', function (el, config) {
        if (!global.Tagify) return;
        return new global.Tagify(el, config);
    });

    // ---------- 静态 Toast 初始化（配合 XfAdmin::toast() 服务端渲染的 .toast 元素） ----------
    // Bootstrap 5 的 Toast 不自动初始化，关闭按钮（data-bs-dismiss="toast"）与自动消失
    // （data-bs-autohide / data-bs-delay）都必须经由 new bootstrap.Toast(el).show() 接管。
    // 该 widget 仅处理扫描入口，参数全部读取元素自带的 data-bs-* 属性，无需额外配置。
    XFAdmin.register('toast', function (el) {
        if (!global.bootstrap || !global.bootstrap.Toast) {
            return;
        }
        if (el.__xfToastBound) {
            return;
        }
        el.__xfToastBound = true;
        var toast = new global.bootstrap.Toast(el);
        el.addEventListener('hidden.bs.toast', function () {
            if (el.parentNode) {
                el.parentNode.removeChild(el);
            }
        });
        toast.show();
        return toast;
    });

    // ---------- 交互 ----------
    XFAdmin.register('sortable', function (el, config) {
        if (!global.Sortable) return;
        var inputId = el.id + '-input';
        var opts = Object.assign({ animation: 150 }, config);
        delete opts.input;
        if (config.input) {
            opts.onSort = function () {
                var ids = Array.prototype.map.call(el.children, function (c) { return c.getAttribute('data-id'); });
                var input = document.getElementById(inputId);
                if (input) input.value = ids.join(',');
            };
        }
        return global.Sortable.create(el, opts);
    });

    // ---------- 嵌套拖拽列表（对齐 INSPINIA misc-nestable.html 的 .nested-sortable） ----------
    XFAdmin.register('nestable', function (el) {
        if (!global.Sortable) return;
        var handle = el.classList.contains('nested-sortable-handle');
        var lists = el.matches('.nested-sortable, .nested-sortable-handle') ? [el] : [];
        el.querySelectorAll('.nested-sortable, .nested-sortable-handle').forEach(function (l) { lists.push(l); });
        // 隐藏 input 渲染在 data-xf 容器之后（避免被 Sortable 视作可拖拽项），需向外查找
        var input = el.querySelector('input[type="hidden"][data-nestable-input]')
            || (el.nextElementSibling && el.nextElementSibling.matches && el.nextElementSibling.matches('input[data-nestable-input]') ? el.nextElementSibling : null)
            || (el.parentElement ? el.parentElement.querySelector('input[type="hidden"][data-nestable-input]') : null);
        function sync() {
            if (!input) return;
            var ids = Array.prototype.map.call(el.querySelectorAll('[data-id]'), function (n) { return n.getAttribute('data-id'); });
            input.value = ids.join(',');
        }
        lists.forEach(function (list) {
            global.Sortable.create(list, {
                group: 'nested',
                handle: handle ? '.sort-handle' : null,
                ghostClass: 'sortable-item-ghost',
                animation: 150, fallbackOnBody: true, swapThreshold: .65,
                onStart: function (e) { e.item.classList.add('sortable-drag'); },
                onEnd: function (e) { e.item.classList.remove('sortable-drag'); sync(); }
            });
        });
        sync();
    });

    XFAdmin.register('jstree', function (el, config) {
        if (!global.jQuery || !global.jQuery.fn.jstree) { xfWarnMissingDep('jstree'); return; }
        return global.jQuery(el).jstree(config);
    });

    /**
     * 权限树（原生实现，零依赖，可在 AJAX 弹窗片段中直接初始化）
     *
     * 组件以 data-xf="perm-tree" 声明，配合 data-xf-config 传入：
     *   { data: [{id,text,children?:[]}], checked: [id,...], hiddenId: '隐藏域id' }
     * 特性：
     *  - 父子联动勾选（父勾子全勾、父取消子全取消）；
     *  - 父节点半选（indeterminate）状态自动回显；
     *  - 勾选变化同步写入 hiddenId 指向的隐藏域（逗号分隔），供后端保存；
     *  - 展开/折叠、全选、清空由 data-xf-tree-* 按钮（在弹窗作用域内）驱动。
     */
    XFAdmin.register('perm-tree', function (el, config) {
        config = config || {};
        var nodes = config.data || [];
        var checked = {};
        (config.checked || []).forEach(function (id) { checked[id] = true; });
        var hiddenId = config.hiddenId || '';

        // 注入一次样式（避免依赖包 CSS，保证在弹窗片段内可用）
        if (!document.getElementById('xf-pt-style')) {
            var s = document.createElement('style');
            s.id = 'xf-pt-style';
            s.textContent = ''
                + '.xf-pt-list{list-style:none;margin:0;padding-left:1rem;}'
                + '.xf-pt-root{padding-left:0;}'
                + '.xf-pt-node{margin:.125rem 0;}'
                + '.xf-pt-row{display:flex;align-items:center;gap:.4rem;padding:.25rem .35rem;border-radius:.35rem;cursor:pointer;}'
                + '.xf-pt-row:hover{background:rgba(0,0,0,.04);}'
                + '.xf-pt-toggle{cursor:pointer;color:#888;transition:transform .15s;flex:0 0 auto;}'
                + '.xf-pt-dot{color:#bbb;font-size:.5rem;flex:0 0 auto;width:1rem;text-align:center;}'
                + '.xf-pt-check{flex:0 0 auto;cursor:pointer;}'
                + '.xf-pt-text{user-select:none;}'
                + '.xf-pt-children{margin-left:.5rem;}';
            document.head.appendChild(s);
        }

        function render(ns, level) {
            if (!ns.length) return '';
            var html = '<ul class="xf-pt-list' + (level === 0 ? ' xf-pt-root' : '') + '">';
            ns.forEach(function (n) {
                var id = String(n.id);
                var kids = (n.children && n.children.length) ? n.children : null;
                var hasKids = !!kids;
                var row = '<div class="xf-pt-row">'
                    + (hasKids
                        ? '<i class="ti ti-chevron-right xf-pt-toggle" data-xf-pt-toggle></i>'
                        : '<i class="ti ti-circle-dot xf-pt-dot"></i>')
                    + '<input type="checkbox" class="xf-pt-check form-check-input" value="' + escapeHtml(id) + '"'
                    + (checked[id] ? ' checked' : '') + '>'
                    + '<span class="xf-pt-text">' + escapeHtml(n.text) + '</span>'
                    + '</div>';
                html += '<li class="xf-pt-node" data-id="' + escapeHtml(id) + '">' + row;
                if (hasKids) { html += '<div class="xf-pt-children">' + render(kids, level + 1) + '</div>'; }
                html += '</li>';
            });
            return html + '</ul>';
        }
        el.innerHTML = render(nodes, 0);

        function syncHidden() {
            if (!hiddenId) return;
            var input = document.getElementById(hiddenId);
            if (!input) return;
            var ids = [];
            el.querySelectorAll('.xf-pt-check:checked').forEach(function (c) { ids.push(c.value); });
            input.value = ids.join(',');
        }

        // 父节点半选状态：根据子孙勾选情况回显
        function refreshIndeterminate() {
            el.querySelectorAll('.xf-pt-node').forEach(function (li) {
                var self = li.querySelector(':scope > .xf-pt-row .xf-pt-check');
                if (!self) return;
                var desc = li.querySelectorAll('.xf-pt-children .xf-pt-check');
                if (!desc.length) return;
                var any = false, all = true;
                desc.forEach(function (c) { if (c.checked) any = true; else all = false; });
                self.indeterminate = any && !all;
            });
        }

        // 勾选变化：子节点跟随父、父节点半选回显
        el.addEventListener('change', function (e) {
            var cb = e.target;
            if (!cb.classList.contains('xf-pt-check')) return;
            var li = cb.closest('.xf-pt-node');
            var checkedNow = cb.checked;
            li.querySelectorAll('.xf-pt-children .xf-pt-check').forEach(function (c) {
                c.checked = checkedNow;
                c.indeterminate = false;
            });
            refreshIndeterminate();
            syncHidden();
        });

        // 展开/折叠
        el.addEventListener('click', function (e) {
            var t = e.target.closest('[data-xf-pt-toggle]');
            if (!t) return;
            var kids = t.closest('.xf-pt-node').querySelector(':scope > .xf-pt-children');
            if (!kids) return;
            var open = kids.style.display !== 'none';
            kids.style.display = open ? 'none' : '';
            t.classList.toggle('ti-chevron-right', open);
            t.classList.toggle('ti-chevron-down', !open);
        });

        // 快捷按钮（展开全部 / 全选 / 清空）：在弹窗作用域内查找，避免影响其它实例
        var scope = el.closest('.modal-body') || el;
        function bindBtn(sel, fn) {
            scope.querySelectorAll(sel).forEach(function (b) {
                if (b.__xfPtBound) return;
                b.__xfPtBound = 1;
                b.addEventListener('click', fn);
            });
        }
        bindBtn('[data-xf-tree-expand]', function () {
            el.querySelectorAll('.xf-pt-children').forEach(function (k) { k.style.display = ''; });
            el.querySelectorAll('[data-xf-pt-toggle]').forEach(function (t) {
                t.classList.remove('ti-chevron-right'); t.classList.add('ti-chevron-down');
            });
        });
        bindBtn('[data-xf-tree-check-all]', function () {
            el.querySelectorAll('.xf-pt-check').forEach(function (c) { c.checked = true; c.indeterminate = false; });
            refreshIndeterminate(); syncHidden();
        });
        bindBtn('[data-xf-tree-uncheck-all]', function () {
            el.querySelectorAll('.xf-pt-check').forEach(function (c) { c.checked = false; c.indeterminate = false; });
            syncHidden();
        });

        refreshIndeterminate();
        syncHidden();
    });

    XFAdmin.register('lightbox', function (el, config) {
        if (!global.GLightbox) return;
        var masonry = config.masonry;
        delete config.masonry;
        var lb = global.GLightbox(Object.assign({ selector: null }, config, { selector: config.selector }));
        if (masonry && global.Masonry) {
            new global.Masonry(el, { percentPosition: true });
        }
        return lb;
    });

    // ---------- 瀑布流（对齐 INSPINIA misc-masonry.html：row + col-* + Masonry.js） ----------
    XFAdmin.register('masonry', function (el) {
        if (!global.Masonry) return;
        var cells = el.querySelectorAll('.masonry-cell');
        if (!cells.length) return;
        var msnry = new global.Masonry(el, {
            itemSelector: '.masonry-cell',
            percentPosition: true,
            columnWidth: cells[0],
            gutter: 0
        });
        // 图片加载完成后重排，避免高度抖动
        if (global.imagesLoaded) {
            global.imagesLoaded(el).on('progress', function () { msnry.layout(); });
        } else {
            setTimeout(function () { msnry.layout(); }, 300);
        }
        return msnry;
    });

    XFAdmin.register('calendar', function (el, config) {
        if (!global.FullCalendar) return;
        config = config || {};
        // 中文本地化（无需额外 locale 文件，直接覆盖按钮/文案）
        var zhDefaults = {
            locale: 'zh-cn',
            firstDay: 1,
            buttonText: { today: '今天', month: '月', week: '周', day: '日', list: '列表' },
            allDayText: '全天',
            noEventsText: '暂无日程',
            moreLinkText: function (n) { return '还有 ' + n + ' 项'; }
        };
        var opts = Object.assign({}, zhDefaults, config);
        delete opts.externalEvents;
        delete opts.interactive;
        delete opts.dotMarkers;

        var palette = {
            primary: '#3e60d5', success: '#0acf97', warning: '#f8ac59',
            danger: '#ed5565', info: '#23c6c8', secondary: '#6c757d'
        };
        var colorNames = { primary: '蓝色', success: '绿色', warning: '橙色', danger: '红色', info: '青色', secondary: '灰色' };

        function pad(n) { return n < 10 ? '0' + n : String(n); }
        function localDate(d) {
            if (!(d instanceof Date)) return '';
            return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate());
        }
        function addDays(dateStr, days) {
            if (!dateStr) return '';
            var d = new Date(String(dateStr).slice(0, 10) + 'T00:00:00');
            if (isNaN(d.getTime())) return String(dateStr).slice(0, 10);
            d.setDate(d.getDate() + days);
            return localDate(d);
        }
        function variantOf(ev) {
            var v = ev && ev.extendedProps && ev.extendedProps.variant;
            if (v && palette[v]) return v;
            var cls = ((ev && ev.classNames) || []).join(' ');
            var m = cls.match(/bg-(primary|success|warning|danger|info|secondary)/);
            return m ? m[1] : 'primary';
        }
        function colorOf(ev) {
            return palette[variantOf(ev)] || palette.primary;
        }
        // 日期圆点标记：按事件起止日期（含 end 当日）逐日绘制彩色圆点，跨天连续显示
        function refreshDots(cal) {
            if (!cal || !el.querySelectorAll) return;
            var dayEls = el.querySelectorAll('.fc-daygrid-day[data-date]');
            if (!dayEls.length) return;
            var byDay = {};
            cal.getEvents().forEach(function (ev) {
                if (!ev.start) return;
                var s = ev.allDay ? localDate(ev.start) : localDate(ev.start);
                var e = ev.end
                    ? localDate(ev.end)
                    : s;
                if (!s) return;
                // FullCalendar 全天事件 end 为排除日；定时事件同日结束无需 +1
                if (ev.allDay && ev.end && e > s) e = addDays(e, -1);
                if (!e || e < s) e = s;
                var cur = s, guard = 0;
                while (cur <= e && guard++ < 400) {
                    (byDay[cur] = byDay[cur] || []).push(colorOf(ev));
                    cur = addDays(cur, 1);
                }
            });
            dayEls.forEach(function (dayEl) {
                var old = dayEl.querySelector('.xf-cal-dots');
                if (old) old.remove();
                var colors = byDay[dayEl.getAttribute('data-date')] || [];
                if (!colors.length) return;
                var box = document.createElement('span');
                box.className = 'xf-cal-dots';
                colors.slice(0, 4).forEach(function (c) {
                    var dot = document.createElement('i');
                    dot.className = 'xf-cal-dot';
                    dot.style.setProperty('--xf-cal-dot-color', c);
                    box.appendChild(dot);
                });
                var top = dayEl.querySelector('.fc-daygrid-day-top');
                if (top) top.appendChild(box);
            });
        }
        function eventsOnDate(cal, dateStr) {
            return cal.getEvents().filter(function (ev) {
                if (!ev.start) return false;
                var s = localDate(ev.start);
                var e = ev.end ? localDate(ev.end) : s;
                if (ev.allDay && ev.end && e > s) e = addDays(e, -1);
                return dateStr >= s && dateStr <= (e || s);
            });
        }
        // 统一「新建 / 点击编辑 / 删除」弹窗：支持起止日期（跨连续多天）与颜色
        function openEventDialog(cal, ev, defaults) {
            var isNew = !ev;
            defaults = defaults || {};
            var startVal = isNew ? (defaults.start || localDate(new Date())) : localDate(ev.start);
            var endVal = isNew
                ? (defaults.end || startVal)
                : (ev.end && (localDate(ev.end) > startVal) ? addDays(localDate(ev.end), -1) : startVal);
            var modal = XFAdmin.formDialog({
                title: isNew ? '新建日程' : '编辑日程',
                size: 'md',
                fields: [
                    { name: 'title', label: '日程标题', required: true, placeholder: '请输入日程内容' },
                    { name: 'start', label: '开始日期', type: 'date', required: true },
                    { name: 'end', label: '结束日期（可跨多天）', type: 'date', required: true },
                    { name: 'variant', label: '标记颜色', type: 'select', options: colorNames }
                ],
                values: {
                    title: isNew ? '' : ev.title,
                    start: startVal,
                    end: endVal,
                    variant: isNew ? (defaults.variant || 'primary') : variantOf(ev)
                },
                submitText: isNew ? '创建日程' : '保存修改',
                extraFooter: isNew ? '' : '<button type="button" class="btn btn-soft-danger xf-cal-delete me-auto"><i class="ti ti-trash me-1"></i>删除日程</button>',
                onSubmit: function (data, done) {
                    if (!data.title || !data.start) { done(true); return; }
                    var end = data.end && data.end >= data.start ? data.end : data.start;
                    var payload = {
                        title: data.title,
                        start: data.start,
                        end: addDays(end, 1), // FullCalendar 全天事件 end 为排除日
                        allDay: true,
                        classNames: ['bg-' + (data.variant || 'primary')],
                        extendedProps: { variant: data.variant || 'primary' }
                    };
                    if (isNew) {
                        cal.addEvent(payload);
                    } else {
                        ev.setProp('title', payload.title);
                        ev.setStart(payload.start);
                        ev.setEnd(payload.end);
                        ev.setClassNames(payload.classNames);
                        ev.setExtendedProp('variant', payload.extendedProps.variant);
                    }
                    refreshDots(cal);
                    XFAdmin.toast({ body: isNew ? '日程「' + data.title + '」已添加' : '日程「' + data.title + '」已更新', variant: 'success' });
                    done(true);
                }
            });
            if (!isNew && modal && modal.el) {
                var delBtn = modal.el.querySelector('.xf-cal-delete');
                if (delBtn) {
                    delBtn.addEventListener('click', function () {
                        ev.remove();
                        refreshDots(cal);
                        XFAdmin.toast({ body: '日程已删除', variant: 'info' });
                        modal.hide();
                    });
                }
            }
        }

        // 默认交互闭环：单击日期新建/编辑、拖拽框选连续多天、点击日程编辑、拖拽调整
        if (config.interactive !== false) {
            opts.selectable = true;
            opts.selectMirror = true;
            opts.editable = opts.editable !== false;
            opts.eventStartEditable = opts.editable !== false;
            opts.eventDurationEditable = opts.editable !== false;
            opts.dayMaxEvents = opts.dayMaxEvents == null ? 3 : opts.dayMaxEvents;
            if (!opts.dateClick) {
                opts.dateClick = function (info) {
                    var hits = eventsOnDate(calendar, info.dateStr);
                    if (hits.length === 1) {
                        openEventDialog(calendar, hits[0]);
                    } else {
                        openEventDialog(calendar, null, { start: info.dateStr, end: info.dateStr });
                    }
                };
            }
            if (!opts.select) {
                opts.select = function (info) {
                    var start = localDate(info.start) || info.startStr.slice(0, 10);
                    var end = info.endStr ? addDays(info.endStr.slice(0, 10), -1) : start;
                    if (end < start) end = start;
                    calendar.unselect();
                    openEventDialog(calendar, null, { start: start, end: end });
                };
            }
            if (!opts.eventClick) {
                opts.eventClick = function (info) {
                    if (info.jsEvent) info.jsEvent.preventDefault();
                    openEventDialog(calendar, info.event);
                };
            }
            if (!opts.eventDrop) {
                opts.eventDrop = function (info) {
                    refreshDots(calendar);
                    XFAdmin.toast({ body: '「' + info.event.title + '」已调整到 ' + localDate(info.event.start), variant: 'info' });
                };
            }
            if (!opts.eventResize) {
                opts.eventResize = function (info) {
                    refreshDots(calendar);
                    XFAdmin.toast({ body: '「' + info.event.title + '」时长已调整', variant: 'info' });
                };
            }
        }
        var calendar = new global.FullCalendar.Calendar(el, opts);
        calendar.render();
        // 圆点标记与视图切换 / 事件增删改同步
        var scheduleDots = function () {
            if (config.dotMarkers === false) return;
            setTimeout(function () { refreshDots(calendar); }, 0);
        };
        ['datesSet', 'eventAdd', 'eventChange', 'eventRemove'].forEach(function (evtName) {
            calendar.on(evtName, scheduleDots);
        });
        scheduleDots();
        // 外部事件拖拽（对齐 INSPINIA calendar.html 的 #external-events）
        if (config.externalEvents && global.FullCalendar.Draggable) {
            var root = el.closest('[data-calendar-root]') || document;
            var src = root.querySelector('#external-events');
            if (src) {
                new global.FullCalendar.Draggable(src, {
                    itemSelector: '.external-event',
                    eventData: function (node) {
                        return { title: node.innerText, className: node.getAttribute('data-class') };
                    }
                });
            }
        }
        return calendar;
    });

    XFAdmin.register('tour', function (el, config) {
        config = config || {};
        // 兼容 tourguidejs 不同版本的全局暴露：window.tourguide.TourGuideClient / window.TourGuideClient
        var TG = (global.tourguide && global.tourguide.TourGuideClient) || global.TourGuideClient;
        if (!TG) {
            console.warn('[XFAdmin] Tour 插件未加载（tourguidejs）');
            return;
        }
        var tg = new TG(Object.assign({
            steps: config.steps || [],
            nextLabel: '下一步', prevLabel: '上一步', finishLabel: '完成',
            exitOnClickOutside: true, showStepDots: true, showStepProgress: true
        }, config.options || {}));
        var start = function () {
            try { tg.start(); } catch (e) { console.warn('[XFAdmin] Tour 启动失败', e); }
        };
        // 触发方式：auto 自动播放；trigger 选择器指定启动按钮；宿主元素自身可点击启动
        if (config.trigger) {
            document.querySelectorAll(config.trigger).forEach(function (btn) { btn.addEventListener('click', start); });
        } else if (!config.auto) {
            el.addEventListener('click', start);
        }
        if (config.auto) setTimeout(start, config.delay || 400);
        return tg;
    });

    XFAdmin.register('clipboard', function (el, config) {
        if (!global.ClipboardJS) return;
        var cb = new global.ClipboardJS(el);
        cb.on('success', function () {
            XFAdmin.toast({ body: (config && config.success) || '已复制！', variant: 'success' });
        });
        return cb;
    });

    XFAdmin.register('sweetalert', function (el, config) {
        if (!global.Swal) return;
        var run = function () {
            global.Swal.fire(config.swal || {}).then(function (result) {
                if (result.isConfirmed) {
                    if (config.confirmUrl) window.location.href = config.confirmUrl;
                    if (config.confirmJs) new Function(config.confirmJs)();
                }
                el.dispatchEvent(new CustomEvent('xf.swal.closed', { detail: result }));
            });
        };
        if (config.auto) { run(); return; }
        el.addEventListener('click', run);
    });

    XFAdmin.register('ladda', function (el) {
        if (!global.Ladda) return;
        var l = global.Ladda.create(el);
        el.addEventListener('click', function () {
            l.start();
            // 表单提交/自定义流程结束后可调用 XFAdmin.get(el).stop()
            if (!el.closest('form')) setTimeout(function () { l.stop(); }, 2000);
        });
        return l;
    });

    // ---------- 数字滚动 ----------
    XFAdmin.register('counter', function (el, config) {
        var target = parseFloat(config.target || el.textContent) || 0;
        var prefix = config.prefix || '';
        var suffix = config.suffix || '';
        var duration = config.duration || 1200;
        var start = null;
        var decimals = (String(config.target).split('.')[1] || '').length;
        function step(ts) {
            if (!start) start = ts;
            var progress = Math.min((ts - start) / duration, 1);
            var eased = 1 - Math.pow(1 - progress, 3);
            el.textContent = prefix + (target * eased).toFixed(decimals).replace(/\B(?=(\d{3})+(?!\d))/g, ',') + suffix;
            if (progress < 1) requestAnimationFrame(step);
        }
        var observer = new IntersectionObserver(function (entries) {
            if (entries[0].isIntersecting) {
                requestAnimationFrame(step);
                observer.disconnect();
            }
        });
        observer.observe(el);
    });

    // ---------- AJAX 表单 ----------
    XFAdmin.register('form', function (form) {
        // 远程表单由 handleRemoteForm 统一接管，避免同一 form 上叠加两套 submit 监听
        if (form.hasAttribute('data-xf-remote') || form.classList.contains('xf-remote-form-bound')) return;
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            if (form.classList.contains('needs-validation') && !form.checkValidity()) {
                form.classList.add('was-validated');
                return;
            }
            var submitBtn = form.querySelector('[type="submit"]');
            if (submitBtn) submitBtn.disabled = true;

            // 与 data-xf-remote 共用 XFAdmin.request：自动 CSRF、同源校验、JSON 解析与错误 toast
            XFAdmin.request(form.action || window.location.href, {
                method: form.getAttribute('method') || 'POST',
                data: new FormData(form),
                silent: true
            }).then(function (result) {
                var type = result.ok ? 'xf.form.success' : 'xf.form.error';
                form.dispatchEvent(new CustomEvent(type, { detail: result, bubbles: true }));
                // 统一走规范化响应处理（message 提示 / url 跳转 3 秒 / 500 异常）
                XFAdmin.handleFormResponse(result, { form: form });
            }).finally(function () {
                if (submitBtn) submitBtn.disabled = false;
            });
        });
    });

    // ---------- 分步向导（纯原生） ----------
    XFAdmin.register('wizard', function (el) {
        var panes = el.querySelectorAll('.xf-wizard-pane');
        var navs = el.querySelectorAll('.xf-wizard-nav [data-step]');
        var progress = el.querySelector('.xf-wizard-progress');
        var prevBtn = el.querySelector('.xf-wizard-prev');
        var nextBtn = el.querySelector('.xf-wizard-next');
        var nextLabel = nextBtn ? nextBtn.textContent : '';
        var finishLabel = nextBtn ? (nextBtn.getAttribute('data-finish-label') || '提交') : '';
        var current = 0;
        var total = panes.length;

        function show(i) {
            if (i < 0 || i >= total) return;
            // 校验当前步骤内的表单元素
            if (i > current) {
                var invalid = false;
                panes[current].querySelectorAll('input,select,textarea').forEach(function (f) {
                    if (f.willValidate && !f.checkValidity()) { f.reportValidity(); invalid = true; }
                });
                if (invalid) return;
            }
            current = i;
            panes.forEach(function (p, idx) { p.classList.toggle('d-none', idx !== i); });
            navs.forEach(function (n, idx) {
                n.classList.toggle('active', idx === i);
                n.classList.toggle('done', idx < i);
            });
            if (prevBtn) prevBtn.disabled = i === 0;
            if (nextBtn) nextBtn.textContent = i === total - 1 ? finishLabel : nextLabel;
            if (progress) progress.style.width = Math.round(((i + 1) / total) * 100) + '%';
            el.dispatchEvent(new CustomEvent('xf.wizard.change', { detail: { step: i } }));
        }

        if (prevBtn) prevBtn.addEventListener('click', function () { show(current - 1); });
        if (nextBtn) nextBtn.addEventListener('click', function () {
            if (current === total - 1) {
                el.dispatchEvent(new CustomEvent('xf.wizard.finish', { detail: { step: current }, bubbles: true }));
                var form = el.closest('form');
                if (form) form.requestSubmit ? form.requestSubmit() : form.submit();
            } else { show(current + 1); }
        });
        navs.forEach(function (n, idx) { n.addEventListener('click', function () { if (idx <= current) show(idx); }); });
        show(0);
        return { goTo: show, next: function () { show(current + 1); }, prev: function () { show(current - 1); } };
    });

    // 注：countdown 的统一定义见稍后「倒计时 / 数字滚动 / 返回顶部」段（基于 data-xf-config 契约），
    // 此处不再重复注册，避免同一组件被两个不兼容实现挂载、互相覆盖。

    // ---------- 看板拖拽 + 搜索过滤 ----------
    // 统一基于 xfadmin 自有 .xf-kanban 体系：
    //   .xf-kanban > .xf-kanban-col[data-column] > (.xf-kanban-head + .xf-kanban-body[data-kanban-list] > a.xf-kanban-card)
    // 优先使用 Sortable.js（若页面已注册该资源），否则降级为原生 HTML5 拖拽，保证跨列拖动始终可用。
    XFAdmin.register('kanban', function (el, config) {
        var lists = el.querySelectorAll('.xf-kanban-body[data-kanban-list]');
        var cols = el.querySelectorAll('.xf-kanban-col[data-column]');
        var instances = [];

        // 实时刷新每个看板列头计数（移动卡片后必须同步）。
        // 保持与 PHP 服务端渲染一致的「(n)」格式，避免拖拽后计数样式突变、被误判为「未更新」。
        function updateCounts() {
            cols.forEach(function (col) {
                var body = col.querySelector('.xf-kanban-body');
                var n = body ? body.querySelectorAll(':scope > .xf-kanban-card').length : 0;
                var cnt = col.querySelector('.xf-kanban-count');
                if (cnt) cnt.textContent = '(' + n + ')';
            });
        }

        // 持久化状态变更：若看板容器声明了 data-xf-update-url，则自动 PATCH 后端
        // 例：<div class="xf-kanban" data-xf="kanban" data-xf-update-url="/admin/api/kanban/move"
        //        data-xf-status-field="status"> ；卡片 data-item 含 {id, status}
        function persistMove(detail, card) {
            var url = el.getAttribute('data-xf-update-url');
            if (!url || !detail.item || !detail.item.id) return;
            var field = el.getAttribute('data-xf-status-field') || 'status';
            var dataset = el.getAttribute('data-xf-dataset');
            var payload = { id: detail.item.id, from: detail.from };
            payload[field] = detail.to;
            if (dataset) payload.dataset = dataset;
            if (window.XFAdmin && typeof window.XFAdmin.request === 'function') {
                // XFAdmin.request 签名是 (url, opts)，必须把 method/data 放进第二个参数
                window.XFAdmin.request(url, { method: 'PATCH', data: payload })
                    .then(function (res) {
                        if (res && res.ok) {
                            try {
                                if (card && card.getAttribute('data-item')) {
                                    var it = JSON.parse(card.getAttribute('data-item'));
                                    it[field] = detail.to;
                                    card.setAttribute('data-item', JSON.stringify(it));
                                }
                            } catch (e) {}
                            if (window.XFAdmin.toast) window.XFAdmin.toast({ body: '状态已更新', variant: 'success' });
                        } else if (window.XFAdmin.toast) {
                            window.XFAdmin.toast({ body: '状态更新失败', variant: 'warning' });
                        }
                    })
                    .catch(function () { if (window.XFAdmin.toast) window.XFAdmin.toast({ body: '状态更新失败', variant: 'warning' }); });
            }
        }

        function emitMove(card, fromCol, toCol, fromIndex, toIndex) {
            // 卡片上的数据对象（data-item 为 JSON），供宿主打印 / 持久化
            var item = null;
            try { item = card.getAttribute('data-item') ? JSON.parse(card.getAttribute('data-item')) : { text: (card.querySelector('.xf-kanban-card-title') || card).textContent.trim() }; } catch (e) { item = null; }
            // 跨列移动时同步更新卡片的 data-item 状态值
            if (fromCol !== toCol && item) {
                var field = el.getAttribute('data-xf-status-field') || 'status';
                item[field] = toCol;
                try { card.setAttribute('data-item', JSON.stringify(item)); } catch (e) {}
            }
            // 调试日志：可在控制台设置 localStorage.debug_kanban=1 开启
            try { if (window.localStorage && window.localStorage.getItem('debug_kanban')) { console.debug('[xf.kanban.move]', { item: item, from: fromCol, to: toCol, fromIndex: fromIndex, toIndex: toIndex }); } } catch (_) { /* noop */ }
            el.dispatchEvent(new CustomEvent('xf.kanban.move', {
                detail: { item: item, from: fromCol, to: toCol, fromIndex: fromIndex, toIndex: toIndex, card: card },
                bubbles: true
            }));
            // 第二个参数传入卡片节点：持久化成功后需要同步更新它的 data-item
            if (fromCol !== toCol) persistMove({ item: item, from: fromCol, to: toCol }, card);
        }

        // 1) Sortable.js 路径
        if (global.Sortable) {
            lists.forEach(function (list) {
                var col = list.closest('.xf-kanban-col');
                instances.push(global.Sortable.create(list, {
                    group: 'xf-kanban', animation: 150, ghostClass: 'bg-primary-subtle',
                    onEnd: function (evt) {
                        var from = (evt.from.closest('.xf-kanban-col') || { getAttribute: function () { return null; } }).getAttribute('data-column');
                        var to = (evt.to.closest('.xf-kanban-col') || { getAttribute: function () { return null; } }).getAttribute('data-column');
                        // 跨列拖动：先刷新计数，再持久化状态（若页面配置了更新接口）
                        updateCounts();
                        emitMove(evt.item, from, to, evt.oldIndex, evt.newIndex);
                    }
                }));
            });
        } else {
            // 2) 原生 HTML5 拖拽降级：卡片 draggable，列体接收 drop
            lists.forEach(function (list) {
                list.querySelectorAll('.xf-kanban-card').forEach(function (card) {
                    card.setAttribute('draggable', 'true');
                    card.addEventListener('dragstart', function (e) {
                        card.classList.add('xf-kanban-dragging');
                        try { e.dataTransfer.setData('text/plain', card.getAttribute('data-item') || ''); } catch (err) {}
                        e.dataTransfer.effectAllowed = 'move';
                    });
                    card.addEventListener('dragend', function () {
                        card.classList.remove('xf-kanban-dragging');
                    });
                });
                list.addEventListener('dragover', function (e) { e.preventDefault(); list.classList.add('xf-kanban-dropzone'); });
                list.addEventListener('dragleave', function () { list.classList.remove('xf-kanban-dropzone'); });
                list.addEventListener('drop', function (e) {
                    e.preventDefault();
                    list.classList.remove('xf-kanban-dropzone');
                    var card = document.querySelector('.xf-kanban-card.xf-kanban-dragging');
                    if (!card) return;
                    var fromCol = (card.closest('.xf-kanban-col') || { getAttribute: function () { return null; } }).getAttribute('data-column');
                    var toCol = (list.closest('.xf-kanban-col') || { getAttribute: function () { return null; } }).getAttribute('data-column');
                    list.appendChild(card);
                    var idx = Array.prototype.indexOf.call(list.children, card);
                    updateCounts();
                    emitMove(card, fromCol, toCol, -1, idx);
                });
            });
        }

        // 顶栏搜索：按卡片文本过滤（标题/标签/说明/成员），无匹配列头计数实时更新
        var search = el.querySelector('[data-kanban-search]');
        if (search) {
            var t = null;
            search.addEventListener('input', function () {
                clearTimeout(t);
                t = setTimeout(function () {
                    var q = search.value.trim().toLowerCase();
                    cols.forEach(function (col) {
                        var hits = 0;
                        col.querySelectorAll('.xf-kanban-body > .xf-kanban-card').forEach(function (card) {
                            var ok = !q || (card.textContent || '').toLowerCase().indexOf(q) !== -1;
                            card.style.display = ok ? '' : 'none';
                            if (ok) hits++;
                        });
                        var cnt = col.querySelector('.xf-kanban-count');
                        if (cnt) cnt.textContent = '(' + hits + ')';
                    });
                }, 200);
            });
        }

        // 新增按钮（列头）：触发事件，交由宿主处理
        el.querySelectorAll('[data-kanban-add]').forEach(function (btn) {
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                var col = btn.closest('.xf-kanban-col');
                el.dispatchEvent(new CustomEvent('xf.kanban.add', {
                    detail: { column: col ? col.getAttribute('data-column') : null },
                    bubbles: true
                }));
            });
        });
        return instances;
    });

    // ---------- 邮件中心：列表搜索过滤 ----------
    XFAdmin.register('email', function (el) {
        var search = el.querySelector('[data-email-search]');
        if (!search) return;
        var t = null;
        search.addEventListener('input', function () {
            clearTimeout(t);
            t = setTimeout(function () {
                var q = search.value.trim().toLowerCase();
                el.querySelectorAll('.email-table tbody tr').forEach(function (tr) {
                    tr.style.display = (!q || (tr.textContent || '').toLowerCase().indexOf(q) !== -1) ? '' : 'none';
                });
            }, 200);
        });
    });

    // ---------- 聊天窗口 ----------
    XFAdmin.register('chat-scroll', function (el) {
        el.scrollTop = el.scrollHeight;
        return { toBottom: function () { el.scrollTop = el.scrollHeight; } };
    });
    XFAdmin.register('chat-form', function (form) {
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            var input = form.querySelector('[name="message"]');
            var text = (input.value || '').trim();
            if (!text) return;
            form.dispatchEvent(new CustomEvent('xf.chat.send', { detail: { text: text }, bubbles: true }));
            var box = (form.closest('.chat-box') || document).querySelector('[data-xf="chat-scroll"]');
            if (box) {
                var wrap = document.createElement('div');
                wrap.className = 'd-flex mb-3 justify-content-end';
                wrap.innerHTML = '<div class="text-end" style="max-width:75%;"><div class="p-2 px-3 rounded bg-primary text-white"></div></div>';
                wrap.querySelector('div div').textContent = text;
                box.appendChild(wrap);
                box.scrollTop = box.scrollHeight;
            }
            input.value = '';
        });
    });

    // ---------- 问题跟踪（前端搜索过滤） ----------
    XFAdmin.register('issues', function (el) {
        var input = el.querySelector('.xf-issue-search');
        if (!input) return;
        input.addEventListener('input', function () {
            var kw = input.value.trim().toLowerCase();
            el.querySelectorAll('.xf-issue-row').forEach(function (tr) {
                tr.style.display = (!kw || tr.textContent.toLowerCase().indexOf(kw) !== -1) ? '' : 'none';
            });
        });
    });

    // ---------- 投票列表（赞成/反对，单向切换） ----------
    XFAdmin.register('votelist', function (el) {
        el.addEventListener('click', function (e) {
            var up = e.target.closest('.xf-vote-up');
            var down = e.target.closest('.xf-vote-down');
            if (!up && !down) return;
            var box = (up || down).closest('.xf-vote-box');
            if (!box) return;
            var countEl = box.querySelector('.xf-vote-count');
            var count = parseInt(countEl.textContent, 10) || 0;
            var state = box.dataset.voted || ''; // '' | 'up' | 'down'
            if (up) {
                if (state === 'up') { count -= 1; state = ''; }
                else { count += state === 'down' ? 2 : 1; state = 'up'; }
            } else {
                if (state === 'down') { count += 1; state = ''; }
                else { count -= state === 'up' ? 2 : 1; state = 'down'; }
            }
            box.dataset.voted = state;
            countEl.textContent = String(count);
            box.querySelector('.xf-vote-up').classList.toggle('text-success', state === 'up');
            box.querySelector('.xf-vote-down').classList.toggle('text-danger', state === 'down');
        });
    });

    // ---------- 待办清单 ----------
    XFAdmin.register('todo', function (el) {
        function recount() {
            var done = el.querySelectorAll('.xf-todo-done').length;
            var total = el.querySelectorAll('.xf-todo-list > li').length;
            var badge = el.querySelector('.xf-todo-count');
            if (badge) badge.textContent = done + '/' + total;
        }
        el.addEventListener('change', function (e) {
            var chk = e.target.closest('.xf-todo-check');
            if (!chk) return;
            chk.closest('li').classList.toggle('xf-todo-done', chk.checked);
            recount();
        });
        el.addEventListener('click', function (e) {
            var del = e.target.closest('.xf-todo-del');
            if (del) { del.closest('li').remove(); recount(); }
        });
        var addForm = el.querySelector('.xf-todo-add');
        if (addForm) {
            addForm.addEventListener('submit', function (e) {
                e.preventDefault();
                var input = addForm.querySelector('input');
                var text = (input.value || '').trim();
                if (!text) return;
                var li = document.createElement('li');
                li.className = 'list-group-item d-flex align-items-center gap-2 px-2 py-2';
                li.innerHTML = '<div class="form-check mb-0"><input class="form-check-input xf-todo-check" type="checkbox"></div>' +
                    '<span class="flex-grow-1"></span>' +
                    '<button type="button" class="btn btn-sm btn-link text-muted xf-todo-del" aria-label="删除"><i class="ti ti-x"></i></button>';
                li.querySelector('span').textContent = text;
                var todoList = el.querySelector('.xf-todo-list');
                if (!todoList) return;
                todoList.appendChild(li);
                input.value = '';
                recount();
            });
        }
        recount();
    });

    // 标签胶囊关闭（事件委托，一次绑定）
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-xf="chip-close"]');
        if (btn) {
            var chip = btn.closest('.badge');
            if (chip) { chip.dispatchEvent(new CustomEvent('xf.chip.close', { bubbles: true })); chip.remove(); }
        }
    });

    // 商品详情画廊缩略图切换（事件委托，多实例互不干扰）
    document.addEventListener('click', function (e) {
        var thumb = e.target.closest('.pd-thumb');
        if (!thumb) return;
        var root = thumb.closest('[data-pd-gallery]');
        if (!root) return;
        var main = root.querySelector('.pd-main');
        if (main && thumb.getAttribute('data-full')) {
            main.src = thumb.getAttribute('data-full');
        }
        root.querySelectorAll('.pd-thumb').forEach(function (t) { t.classList.remove('border-primary'); });
        thumb.classList.add('border-primary');
    });

    /* ------------------------------------------------------------------
     * 便捷 API
     * ---------------------------------------------------------------- */
    XFAdmin.toast = function (opts) {
        opts = opts || {};
        var container = document.querySelector('.xf-toast-container');
        if (!container) {
            container = document.createElement('div');
            container.className = 'xf-toast-container toast-container position-fixed top-0 end-0 p-3';
            container.style.zIndex = 1090;
            document.body.appendChild(container);
        }
        // variant 直接拼接进 class，必须白名单，杜绝 `" onmouseover=...` 属性逃逸
        var variant = safeToken(opts.variant || 'primary', 'primary', XF_VARIANTS);
        var toastEl = document.createElement('div');
        toastEl.className = 'toast align-items-center text-bg-' + variant + ' border-0';
        toastEl.setAttribute('role', 'alert');
        // 关闭按钮按底色深浅选择：light/warning 是浅底，白色 × 几乎看不见，用深色；
        // dark/danger/primary 等深底沿用 btn-close-white。
        var lightToastVariants = ['light', 'warning'];
        var closeCls = lightToastVariants.indexOf(variant) >= 0 ? 'btn-close' : 'btn-close btn-close-white';
        toastEl.innerHTML = '<div class="d-flex"><div class="toast-body"></div>' +
            '<button type="button" class="'+closeCls+' me-2 m-auto" data-bs-dismiss="toast"></button></div>';
        toastEl.querySelector('.toast-body').textContent = opts.body || '';
        container.appendChild(toastEl);
        if (global.bootstrap && global.bootstrap.Toast) {
            var t = new global.bootstrap.Toast(toastEl, { delay: opts.delay || 4000 });
            toastEl.addEventListener('hidden.bs.toast', function () { toastEl.remove(); });
            t.show();
        }
        return toastEl;
    };

    /* ------------------------------------------------------------------
     * Bootstrap 校验表单（非 AJAX）与 tooltip/popover 兜底初始化
     * ---------------------------------------------------------------- */
    function initBootstrapExtras(root) {
        root = root || document;
        Array.prototype.forEach.call(root.querySelectorAll('form.needs-validation:not([data-xf])'), function (form) {
            if (form.__xfValidated) return;
            form.__xfValidated = true;
            form.addEventListener('submit', function (e) {
                if (!form.checkValidity()) {
                    e.preventDefault();
                    e.stopPropagation();
                }
                form.classList.add('was-validated');
            });
        });
        // 全局托管远程表单：任何标记 data-xf-remote 的 <form> 自动获得
        // AJAX 提交 + 接收处理（成功 toast/刷新/关闭，失败回填校验错误），与登录页逻辑一致。
        XFAdmin.bindRemoteForms(root);
        if (global.bootstrap) {
            Array.prototype.forEach.call(root.querySelectorAll('[data-bs-toggle="tooltip"]'), function (el) {
                if (!global.bootstrap.Tooltip.getInstance(el)) new global.bootstrap.Tooltip(el);
            });
            Array.prototype.forEach.call(root.querySelectorAll('[data-bs-toggle="popover"]'), function (el) {
                if (!global.bootstrap.Popover.getInstance(el)) new global.bootstrap.Popover(el);
            });
        }
    }

    /* 托管远程表单：拦截 submit -> AJAX 提交 -> 成功刷新/关闭、失败回填校验错误。
     * 与 XFAdmin.handleRemoteForm 复用同一套逻辑；定位所有 [data-xf-remote] 且尚未接管的 form。 */
    XFAdmin.bindRemoteForms = function (root) {
        root = root || document;
        Array.prototype.forEach.call(root.querySelectorAll('form[data-xf-remote]:not(.xf-remote-form-bound)'), function (form) {
            form.classList.add('xf-remote-form-bound');
            XFAdmin.handleRemoteForm(form, {
                reload: form.hasAttribute('data-xf-reload') ? form.getAttribute('data-xf-reload') !== 'false' : true,
                tableEl: form.getAttribute('data-xf-table')
            });
        });
    };

    /* 加载/忙碌按钮：点击后切换为忙碌态（显示 spinner、禁用按钮），避免重复提交。
     * 支持 data-loading-reset="0" 控制提交后是否自动恢复。 */
    XFAdmin.bindLoadingButtons = function (root) {
        root = root || document;
        Array.prototype.forEach.call(root.querySelectorAll('.xf-lbtn:not([data-xf-lbtn-bound])'), function (btn) {
            btn.setAttribute('data-xf-lbtn-bound', '1');
            btn.addEventListener('click', function () {
                XFAdmin.setLoading(btn, true);
                // 非表单提交场景（纯 JS 操作）下，若未显式声明保持忙碌，2s 后自动恢复。
                if (btn.getAttribute('data-loading-reset') === '0') return;
                if (btn.closest('form')) return; // 表单提交由后端响应或页面跳转控制恢复
                setTimeout(function () { XFAdmin.setLoading(btn, false); }, 2000);
            });
        });
    };

    /* 设置/取消按钮忙碌态 */
    XFAdmin.setLoading = function (btn, on) {
        if (!btn) return;
        var label = btn.querySelector('.xf-lbtn-label');
        var spin = btn.querySelector('.xf-lbtn-spinner');
        if (on) {
            btn.classList.add('disabled');
            btn.setAttribute('disabled', 'disabled');
            if (label) label.style.visibility = 'hidden';
            if (spin) spin.classList.remove('d-none');
        } else {
            btn.classList.remove('disabled');
            btn.removeAttribute('disabled');
            if (label) label.style.visibility = '';
            if (spin) spin.classList.add('d-none');
        }
    };

    /* ------------------------------------------------------------------
     * 命令面板（Command Palette）：Ctrl/Cmd+K 唤起，模糊搜索命令并跳转/触发
     * ------------------------------------------------------------------ */
    XFAdmin.initCommandPalette = function (cfg) {
        cfg = cfg || {};
        var modal = document.getElementById(cfg.id);
        if (!modal || modal.__xfCmdBound) return;
        modal.__xfCmdBound = true;
        var input = modal.querySelector('.xf-cmd-input');
        var list = modal.querySelector('.xf-cmd-list');
        var empty = modal.querySelector('.xf-cmd-empty');
        var items = Array.prototype.slice.call(list ? list.querySelectorAll('.xf-cmd-item') : []);
        var hotkey = (cfg.hotkey || 'meta+k').toLowerCase();

        // 快捷键唤起（同实例幂等绑定，避免 AJAX 重扫重复弹窗）
        document.addEventListener('keydown', function (e) {
            var want = hotkey.split('+');
            var ctrl = want.indexOf('ctrl') > -1 || want.indexOf('meta') > -1;
            var key = want[want.length - 1];
            if (ctrl && (e.ctrlKey || e.metaKey) && (e.key || '').toLowerCase() === key) {
                e.preventDefault();
                var bs = global.bootstrap && global.bootstrap.Modal ? global.bootstrap.Modal.getOrCreateInstance(modal) : null;
                if (bs) bs.show(); else modal.classList.add('show');
                if (input) setTimeout(function () { input.focus(); }, 50);
            }
        });

        // 模糊过滤
        if (input) {
            input.addEventListener('input', function () {
                var q = (input.value || '').trim().toLowerCase();
                var shown = 0;
                items.forEach(function (it) {
                    var hit = !q || (it.textContent || '').toLowerCase().indexOf(q) > -1;
                    it.style.display = hit ? '' : 'none';
                    if (hit) shown++;
                });
                if (empty) empty.classList.toggle('d-none', shown > 0);
            });
        }
        // 执行命令
        items.forEach(function (it) {
            it.addEventListener('click', function () {
                var url = it.getAttribute('data-url');
                var action = it.getAttribute('data-action');
                if (action && XFAdmin.onCommand) { XFAdmin.onCommand(action, { el: it }); }
                // 跳转前做同源白名单校验，防止动态注入的命令项跳到外部站点
                var safeUrl = url ? safeRedirect(url) : '';
                if (safeUrl) { window.location.href = safeUrl; }
                var bs = global.bootstrap && global.bootstrap.Modal ? global.bootstrap.Modal.getOrCreateInstance(modal) : null;
                if (bs) bs.hide();
            });
        });
    };
    XFAdmin.commandHandlers = {};
    XFAdmin.onCommand = function (name, fn) { XFAdmin.commandHandlers[name] = fn; return XFAdmin; };

    /* ------------------------------------------------------------------
     * 拖拽上传（Dropzone）：拖拽/点击选择，自动 XFAdmin.request 上传
     * ------------------------------------------------------------------ */
    XFAdmin.initDropzone = function (cfg) {
        cfg = cfg || {};
        var box = document.getElementById(cfg.id);
        if (!box) return;
        var input = box.querySelector('.xf-dropzone-input');
        var listEl = box.querySelector('.xf-dropzone-list');
        var url = box.getAttribute('data-url') || '';
        var maxSize = parseInt(box.getAttribute('data-max-size') || '10', 10) * 1024 * 1024;
        var multiple = box.getAttribute('data-multiple') === '1';
        var field = box.getAttribute('data-name') || 'file';

        var renderItem = function (f) {
            var el = document.createElement('div');
            el.className = 'xf-dropzone-file badge bg-soft-secondary d-inline-flex align-items-center gap-1 mb-1';
            el.innerHTML = '<i class="ti ti-file"></i><span>' + escapeHtml(f.name) + '</span>'
                + (f.size ? '<small class="text-muted">(' + (f.size / 1024).toFixed(0) + 'KB)</small>' : '')
                + '<i class="ti ti-x ms-1 xf-dropzone-rm" style="cursor:pointer"></i>';
            el.querySelector('.xf-dropzone-rm').addEventListener('click', function () { el.remove(); });
            return el;
        };
        // 已存在文件
        (cfg.initial || []).forEach(function (f) { if (listEl) listEl.appendChild(renderItem(f)); });

        box.addEventListener('click', function (e) { if (e.target === box || e.target.classList.contains('ti-cloud-upload') || e.target.tagName === 'P' || e.target.tagName === 'SMALL') { if (input) input.click(); } });
        ['dragover', 'dragenter'].forEach(function (ev) { box.addEventListener(ev, function (e) { e.preventDefault(); box.classList.add('border-primary'); }); });
        ['dragleave', 'drop'].forEach(function (ev) { box.addEventListener(ev, function (e) { e.preventDefault(); box.classList.remove('border-primary'); }); });
        box.addEventListener('drop', function (e) {
            if (e.dataTransfer && e.dataTransfer.files) handleFiles(e.dataTransfer.files);
        });
        if (input) input.addEventListener('change', function () { handleFiles(input.files); input.value = ''; });

        function handleFiles(fileList) {
            Array.prototype.slice.call(fileList).forEach(function (file) {
                if (file.size > maxSize) { XFAdmin.toast && XFAdmin.toast({ body: file.name + ' 超出大小限制', variant: 'warning' }); return; }
                var item = listEl ? listEl.appendChild(renderItem({ name: file.name, size: file.size })) : null;
                if (!url) return;
                var formData = new FormData();
                formData.append(field, file);
                // XFAdmin.request 只识别 opts.data（不是 body）；成功时应调用已注册的回调，
                // 而非再次调用 onUpload 注册函数本身（原实现上传后永远不触发业务回调）。
                XFAdmin.request(url, { method: 'POST', data: formData }).then(function (res) {
                    if (!res || !res.ok) return;
                    var handler = XFAdmin.uploadHandlers[cfg.id];
                    if (typeof handler === 'function') {
                        try { handler(res.data, file); } catch (error) { console.error('[XFAdmin] onUpload 回调失败', error); }
                    }
                });
            });
        }
    };
    XFAdmin.uploadHandlers = {};
    XFAdmin.onUpload = function (id, fn) { XFAdmin.uploadHandlers[id] = fn; return XFAdmin; };

    /* ------------------------------------------------------------------
     * 启动
     * ---------------------------------------------------------------- */
    /* 密码强度条：绑定 .password-input 输入到同组 .password-bar（AuthPage / PasswordStrength 复用） */
    function initPasswordStrength(root) {
        root = root || document;
        Array.prototype.forEach.call(root.querySelectorAll('.password-input'), function (input) {
            if (input.__xfPwdBound) return;
            input.__xfPwdBound = true;
            var bar = input.closest('.mb-3') ? input.closest('.mb-3').querySelector('.password-bar') : null;
            if (!bar) return;
            function score(v) {
                if (!v) return 0;
                var s = 0;
                if (v.length >= 8) s++;
                if (/[A-Z]/.test(v) && /[a-z]/.test(v)) s++;
                if (/\d/.test(v)) s++;
                if (/[^A-Za-z0-9]/.test(v)) s++;
                if (v.length >= 12) s++;
                return s; // 0..5
            }
            input.addEventListener('input', function () {
                var s = score(input.value);
                bar.className = 'password-bar';
                if (input.value) {
                    if (s <= 2) bar.classList.add('weak');
                    else if (s === 3 || s === 4) bar.classList.add('medium');
                    else bar.classList.add('strong');
                }
            });
        });
    }

    /* 验证码交互：图片刷新 + 滑块占位 */
    function initCaptcha(root) {
        root = root || document;
        // 图片刷新
        Array.prototype.forEach.call(root.querySelectorAll('[data-xf-captcha-refresh]'), function (btn) {
            if (btn.__xfCapBound) return;
            btn.__xfCapBound = true;
            btn.addEventListener('click', function () {
                var id = btn.getAttribute('data-xf-captcha-refresh');
                // 属性值直接拼进选择器有注入/语法错误风险，统一转义（CSS.escape 缺失时按属性遍历兜底）
                var img = null;
                if (typeof CSS !== 'undefined' && CSS.escape) {
                    img = root.querySelector('img[data-xf-captcha="' + CSS.escape(id) + '"]');
                } else {
                    Array.prototype.some.call(root.querySelectorAll('img[data-xf-captcha]'), function (n) {
                        if (n.getAttribute('data-xf-captcha') === id) { img = n; return true; }
                        return false;
                    });
                }
                if (img) {
                    var base = img.getAttribute('src').split('?')[0];
                    img.setAttribute('src', base + '?t=' + Date.now());
                }
            });
        });
        // 滑块占位交互（演示：拖到最右视为通过）
        Array.prototype.forEach.call(root.querySelectorAll('[data-xf-captcha-slide]'), function (box) {
            if (box.__xfSlideBound) return;
            box.__xfSlideBound = true;
            box.addEventListener('click', function () {
                box.querySelector('span.badge') && (box.querySelector('span.badge').className = 'badge bg-success me-2');
                box.querySelector('.text-muted') && (box.querySelector('.text-muted').textContent = '验证通过');
                var input = box.parentNode.querySelector('input[type=hidden]');
                if (input) input.value = '1';
            });
        });
    }

    function boot() {
        XFAdmin.scan(document);
        initBootstrapExtras(document);
        XFAdmin.bindLoadingButtons(document);
        XFAdmin.bindXfPageLinks(document);
        XFAdmin.bindTwoFactor(document);
        XFAdmin.bindQtyStepper(document);
        initPasswordStrength(document);
        initCaptcha(document);
        XFAdmin.bindInvoicePrint(document);
        XFAdmin.bindAutosize(document);
        XFAdmin.bindTopbarSearch();
        XFAdmin.bindTreeView(document);
        XFAdmin.bindIconSet(document);
        XFAdmin._readyQueue.forEach(function (fn) {
            try { fn(); } catch (e) { console.error('[XFAdmin] onReady', e); }
        });
        XFAdmin._readyQueue = [];
    }

    /* ------------------------------------------------------------------
     * 自适应高度文本域：textarea.autosize 随内容自动增高（事件委派，兼容 AJAX 插入）
     * ---------------------------------------------------------------- */
    XFAdmin.bindAutosize = function (root) {
        root = root || document;
        function grow(ta) {
            ta.style.height = 'auto';
            ta.style.height = (ta.scrollHeight + 2) + 'px';
        }
        Array.prototype.forEach.call(root.querySelectorAll('textarea.autosize'), function (ta) {
            if (ta.__xfAutosizeBound) return;
            ta.__xfAutosizeBound = true;
            ta.addEventListener('input', function () { grow(ta); });
            grow(ta);
        });
    };

    /* ------------------------------------------------------------------
     * 通用「页内弹窗链接」：[data-xf-page] 点击后用可最大化弹窗加载服务端页面。
     * 用于画廊/卡片/看板/会话等多样性视图中的查看入口，统一复用 editPage 弹窗。
     * ---------------------------------------------------------------- */
    XFAdmin.bindXfPageLinks = function (root) {
        root = root || document;
        Array.prototype.forEach.call(root.querySelectorAll('[data-xf-page]'), function (el) {
            if (el.__xfPageBound) return;
            el.__xfPageBound = true;
            el.addEventListener('click', function (e) {
                // 卡片内的领域快捷按钮（data-xf-op）不触发详情弹窗
                if (e.target && typeof e.target.closest === 'function' && e.target.closest('[data-xf-op]')) {
                    return;
                }
                e.preventDefault();
                var url = el.getAttribute('data-xf-page');
                var title = el.getAttribute('data-xf-title') || '详情';
                if (!url) return;
                XFAdmin.pageDialog(url, { title: title, size: el.getAttribute('data-xf-size') || 'lg', maximizable: true, reload: false });
            });
        });
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }

    /* ------------------------------------------------------------------
     * 离线优先：外部图片加载失败时优雅降级为本地占位 SVG
     * 仅对 http(s) 外部资源生效；本地资源（/zxf/xfadmin、data:）不受影响。
     * 避免离线/外网被拦截时出现“破图”。
     * ---------------------------------------------------------------- */
    (function () {
        var PLACEHOLDER = 'data:image/svg+xml;utf8,' + encodeURIComponent(
            "<svg xmlns='http://www.w3.org/2000/svg' width='100' height='100'>" +
            "<rect width='100' height='100' fill='#e9ecef'/>" +
            "<g fill='#adb5bd'><circle cx='38' cy='36' r='9'/>" +
            "<path d='M22 74l24-30 16 20 11-13 14 17z'/></g></svg>"
        );
        document.addEventListener('error', function (e) {
            var el = e.target;
            if (!el || el.tagName !== 'IMG') return;
            var src = el.getAttribute('src') || '';
            if (/^(https?:)?\/\//i.test(src) && !el.dataset.xfImgFallback) {
                el.dataset.xfImgFallback = '1';
                el.src = PLACEHOLDER;
            }
        }, true);
    })();

    /* ------------------------------------------------------------------
     * 后台框架交互（主题 / 侧边栏 / 全屏 / 子菜单 / 定制面板）
     * ----------------------------------------------------------------
     * 【重要维护约定 · 勿回退】
     * 这些交互全部由 INSPINIA 原版 app.js 的 App / LayoutCustomizer /
     * ThemeCustomizer 负责，本包已原样内置并在 xfadmin.js 之前加载：
     *
     *   · .sidenav-toggle-button  -> LayoutCustomizer._toggleSidebar()
     *       依据 html[data-sidenav-size] 在 default/condensed/compact/
     *       offcanvas 间切换，offcanvas 态下创建 #custom-backdrop 遮罩，
     *       并联动 html.sidebar-enable。
     *   · .button-on-hover        -> on-hover / on-hover-active 切换
     *   · .button-close-offcanvas -> 移除 sidebar-enable + hideBackdrop()
     *   · #light-dark-mode        -> changeTheme() 并写入 __CONFIG__ 存储
     *   · .side-nav 子菜单        -> Bootstrap Collapse（data-bs-toggle=collapse），
     *       并做「同级互斥收起 + 按当前 URL 自动高亮父链 + 滚动定位」
     *   · 定制面板 input[name=data-*] -> LayoutCustomizer.initSwitchListener()
     *   · 响应式 _adjustLayout()  -> ≤767.98 强制 offcanvas，≤1140 强制 condensed
     *
     * 此前本文件重复实现了上述逻辑（用 body.sidenav-open + 自造 ::after 遮罩 +
     * .side-nav-item.open 手动展开 + 自己的 localStorage 键），与 app.js 的
     * 监听器【同时绑定在同一元素上】，一次点击触发两套互相抵消的状态机，
     * 表现为：菜单按钮点了没反应/闪一下复原、子菜单无动画、
     * 折叠态与模板不一致、主题偏好两套存储互相覆盖。
     *
     * 因此这里【不再绑定任何 chrome 事件】，仅做两件 app.js 未覆盖的补充：
     *   1) [data-toggle="fullscreen"] 全屏切换（模板 dist 未内置该绑定）；
     *   2) 兜底：当页面未引入 app.js（如独立组件文档页）时，
     *      才最小化启用侧边栏折叠，避免完全不可用。
     * ---------------------------------------------------------------- */
    (function () {
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', initChrome);
        } else {
            initChrome();
        }

        function initChrome() {
            // 1) 全屏切换（app.js 未提供）
            Array.prototype.forEach.call(document.querySelectorAll('[data-toggle="fullscreen"]'), function (b) {
                b.addEventListener('click', function (e) {
                    e.preventDefault();
                    var el = document.documentElement;
                    var req = el.requestFullscreen || el.webkitRequestFullscreen;
                    var exit = document.exitFullscreen || document.webkitExitFullscreen;
                    if (!document.fullscreenElement && !document.webkitFullscreenElement) {
                        if (req) req.call(el);
                    } else if (exit) {
                        exit.call(document);
                    }
                });
            });

            // 2) 兜底：仅在未加载 app.js 时接管侧边栏折叠，
            //    保证脱离完整后台布局的独立页面（如组件文档页）仍可用；有 app.js 时绝不介入。
            //
            // 注意：app.js 内的 App / LayoutCustomizer 等 class 是【脚本作用域】声明，
            // 不会挂到 window 上，因此不能用 typeof window.LayoutCustomizer 判断，
            // 否则恒为 undefined、兜底逻辑会与 app.js 重复绑定，一次点击触发两次
            // 切换而互相抵消（表现为“点击菜单按钮没反应”）。
            // 这里改用 app.js 启动后必然产生的 DOM 副作用来判定：
            // LayoutCustomizer.init() 会为 html 补上 data-sidenav-size 等布局属性。
            var htmlEl = document.documentElement;
            var appLoaded = htmlEl.hasAttribute('data-sidenav-size')
                || htmlEl.hasAttribute('data-layout')
                || typeof window.config !== 'undefined';
            if (appLoaded) return;

            Array.prototype.forEach.call(document.querySelectorAll('.sidenav-toggle-button'), function (b) {
                b.addEventListener('click', function (e) {
                    e.preventDefault();
                    var size = htmlEl.getAttribute('data-sidenav-size');
                    if (window.innerWidth <= 767.98) {
                        htmlEl.classList.toggle('sidebar-enable');
                        htmlEl.setAttribute('data-sidenav-size', 'offcanvas');
                    } else {
                        htmlEl.setAttribute('data-sidenav-size', size === 'condensed' ? 'default' : 'condensed');
                    }
                });
            });
            var closeBtn = document.querySelector('.button-close-offcanvas');
            if (closeBtn) {
                closeBtn.addEventListener('click', function () {
                    htmlEl.classList.remove('sidebar-enable');
                });
            }
        }
    })();

    /* ------------------------------------------------------------------
     * TopNav 顶部水平导航
     *
     * 桌面端（≥992px）：级联展开完全由 CSS :hover 负责（框架 app.min.css 已实现），
     *   这里只做「边界避让」——子面板超出视口右侧时翻转到左侧。
     * 移动端（<992px）：菜单折叠进 collapse 面板，父项点击切换手风琴，
     *   需阻止 Bootstrap dropdown 的默认浮层定位。
     * ---------------------------------------------------------------- */
    (function () {
        var DESKTOP = 992;

        function ready(fn) {
            if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', fn);
            else fn();
        }

        function isDesktop() {
            return window.innerWidth >= DESKTOP;
        }

        ready(function () {
            var roots = document.querySelectorAll('.topnav-inline');
            if (!roots.length) return;

            Array.prototype.forEach.call(roots, function (root) {
                // ---- 移动端手风琴 ----
                // 必须用【捕获阶段】：Bootstrap 的 dropdown 在 document 上监听，
                // 冒泡阶段再 stopPropagation 已经晚了（浮层定位会覆盖手风琴状态）。
                root.addEventListener('click', function (e) {
                    if (isDesktop()) return;
                    var toggle = e.target.closest('.dropdown-toggle');
                    if (!toggle || !root.contains(toggle)) return;

                    e.preventDefault();
                    e.stopPropagation();
                    // 阻断同元素上其它监听器（含 Bootstrap 的委托处理）
                    if (e.stopImmediatePropagation) e.stopImmediatePropagation();

                    // 一级项 toggle 的父级是 <li.nav-item>，深层项是 <div.dropdown>
                    var parent = toggle.parentElement;
                    var menu = parent ? parent.querySelector(':scope > .dropdown-menu') : null;
                    if (!menu) return;

                    var willOpen = !menu.classList.contains('show');
                    // 收起同级其它分支
                    var siblings = parent.parentElement
                        ? parent.parentElement.querySelectorAll(':scope > * > .dropdown-menu.show')
                        : [];
                    Array.prototype.forEach.call(siblings, function (m) {
                        if (m !== menu) m.classList.remove('show');
                    });
                    menu.classList.toggle('show', willOpen);
                    toggle.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
                }, true);

                // ---- 桌面端边界避让 + 定位 ----
                // 浮出面板用 position:fixed（由 CSS 桌面端声明），脱离 .navbar-nav
                // 的 overflow-x 滚动裁剪上下文（否则滚动容器会把 absolute 浮出的
                // 二级/三级菜单裁掉，表现为「点一级菜单不显示下拉」）。
                // 这里只负责把菜单钉到触发器下方，并做左右边界翻转。
                function place(menu, trigger) {
                    if (!menu || !isDesktop() || !trigger) return;
                    // 强制 fixed：脱离 .navbar-nav 的 overflow-x 滚动裁剪上下文，
                    // 否则滚动容器会把浮出的二/三级菜单裁掉。
                    // 注意：app-topbar 为 position:sticky，会成为 fixed 后代的包含块；
                    // 深层菜单的父级 .dropdown-menu 也是 fixed（建立包含块）。因此
                    // fixed 元素的坐标是「相对其包含块」而非视口。本函数据此用
                    // 视口坐标相减得到相对包含块的偏移，避免多层 fixed 坐标叠加偏移。
                    menu.style.position = 'fixed';
                    menu.classList.remove('xf-flip-start', 'xf-flip-end');
                    // 先清除上一次的内联定位，才能正确测量菜单自身尺寸
                    menu.style.left = '';
                    menu.style.top = '';
                    menu.style.right = '';

                    var r = trigger.getBoundingClientRect();
                    var vw = document.documentElement.clientWidth;
                    var vh = document.documentElement.clientHeight;
                    var mw = menu.offsetWidth || 240;
                    var mh = menu.offsetHeight || 0;

                    // 本菜单的包含块：深层菜单=父级 .dropdown-menu；顶层=app-topbar
                    var parentMenu = menu.parentElement && menu.parentElement.parentElement
                        ? menu.parentElement.parentElement : null;
                    var isTop = !parentMenu || !parentMenu.classList.contains('dropdown-menu');
                    var base = isTop
                        ? (document.querySelector('.app-topbar') || document.body).getBoundingClientRect()
                        : parentMenu.getBoundingClientRect();

                    var bLeft = base.left, bTop = base.top;

                    if (isTop) {
                        // 一级 / Mega：触发器正下方、左缘对齐（相对顶栏）
                        var left = r.left - bLeft;
                        var top = r.bottom - bTop;
                        if (r.right + mw > vw - 8) {
                            // 右侧放不下 → 右对齐到触发器
                            left = Math.max(8 - bLeft, r.right - bLeft - mw);
                            menu.classList.add('xf-flip-end');
                        }
                        if (top + mh > vh - 8) top = Math.max(8 - bTop, vh - mh - 8 - bTop);
                        menu.style.left = Math.max(0, left) + 'px';
                        menu.style.top = Math.max(0, top) + 'px';
                    } else {
                        // 深层（二/三/...级）：紧贴父级面板右缘、与触发器上缘对齐
                        var l2 = r.right - bLeft;
                        var t2 = r.top - bTop;
                        if (r.right + mw > vw - 8) {
                            // 右侧放不下 → 翻到父级面板左侧
                            l2 = (r.left - bLeft) - mw;
                            menu.classList.add('xf-flip-start');
                        }
                        if (l2 < 0) l2 = 0;
                        if (r.top - bTop + mh > vh - 8) t2 = Math.max(0, vh - mh - 8 - bTop);
                        menu.style.left = l2 + 'px';
                        menu.style.top = t2 + 'px';
                    }
                }

                root.addEventListener('mouseover', function (e) {
                    if (!isDesktop()) return;
                    var item = e.target.closest('.dropdown');
                    if (!item || !root.contains(item)) return;
                    var menu = item.querySelector(':scope > .dropdown-menu');
                    if (menu) {
                        var trigger = item.querySelector(':scope > .dropdown-toggle, :scope > a.nav-link');
                        requestAnimationFrame(function () { place(menu, trigger); });
                    }
                });
                // 鼠标离开整条菜单后清除内联定位，回到 CSS 默认
                root.addEventListener('mouseleave', function () {
                    if (!isDesktop()) return;
                    clearInlinePosition(root);
                });

                function clearInlinePosition(scope) {
                    Array.prototype.forEach.call(
                        scope.querySelectorAll('.dropdown-menu'),
                        function (m) {
                            m.style.position = '';
                            m.style.left = '';
                            m.style.top = '';
                            m.style.right = '';
                        }
                    );
                }
            });

            // 视口切换时清理状态，避免移动端 .show 残留到桌面端，
            // 同时清除桌面端注入的 inline position/left/top，让对端 CSS 接管。
            var lastDesktop = isDesktop();
            window.addEventListener('resize', function () {
                var now = isDesktop();
                if (now === lastDesktop) return;
                lastDesktop = now;
                Array.prototype.forEach.call(
                    document.querySelectorAll('.topnav-inline .dropdown-menu'),
                    function (m) {
                        m.classList.remove('show', 'xf-flip-start', 'xf-flip-end');
                        m.style.position = '';
                        m.style.left = '';
                        m.style.top = '';
                        m.style.right = '';
                    }
                );
            });
        });
    })();

    function onReady(fn) {
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', fn);
        else fn();
    }

    /* ==================== 弹窗页单元格渲染器（page） ====================
     * 列配置 'page' => '/user/{id}/edit' 或 ['url'=>..,'title'=>..,'size'=>..,'frame'=>..,'reload'=>..,'text'=>..,'icon'=>..]
     * 单元格值渲染为链接，点击弹窗加载后端页面；关闭弹窗后可选自动刷新本表（默认刷新）。
     * 复用声明式 data-xf-page-dialog 触发器，无需额外绑定。 */
    XFAdmin.cellRenderers.page = function (data, row, cfg, meta) {
        // URL 与标题均支持 {字段} 占位（取当前行数据）
        function fill(tpl, enc) {
            return String(tpl || '').replace(/\{(\w+)\}/g, function (m, k) {
                return row && row[k] != null ? (enc ? encodeURIComponent(row[k]) : String(row[k])) : m;
            });
        }
        var url = fill(cfg.url, true);
        var title = fill(cfg.title, false);
        var text = cfg.text != null ? fill(cfg.text, false) : (data == null ? '' : String(data));
        var tableId = '';
        try { tableId = meta.settings.nTable.id; } catch (e) { /* 非 DataTables 上下文 */ }
        return '<a href="javascript:void(0);" class="xf-cell-page link-primary text-decoration-underline-hover"' +
            ' data-xf-page-dialog="' + escapeHtml(url) + '"' +
            ' data-xf-title="' + escapeHtml(title || text) + '"' +
            ' data-xf-size="' + escapeHtml(cfg.size || 'lg') + '"' +
            (cfg.frame ? ' data-xf-frame' : '') +
            (tableId ? ' data-xf-table="#' + tableId + '"' : '') +
            (cfg.reload === false ? ' data-xf-reload="false"' : '') + '>' +
            (cfg.icon ? '<i class="' + escapeHtml(XFAdmin.iconClass(cfg.icon)) + ' me-1"></i>' : '') + escapeHtml(text) + '</a>';
    };

    /* ==================== 弹窗子页 ↔ 父页面通信桥 ====================
     * 在 iframe 弹窗内加载的子页面中调用（同源）：
     *   XFAdmin.dialogBridge.close()            关闭弹窗
     *   XFAdmin.dialogBridge.closeAndReload()   关闭弹窗并刷新父页表格（或整页）
     *   XFAdmin.dialogBridge.markReload()       仅标记「关闭时需刷新」（不立即关闭）
     *   XFAdmin.dialogBridge.toast(msg, variant) 在父页面弹出提示
     *   XFAdmin.dialogBridge.inDialog           是否运行于弹窗 iframe 内
     * 非 iframe 环境下自动降级为本地行为，代码可两用。 */
    XFAdmin.dialogBridge = (function () {
        var inFrame = false;
        try { inFrame = global.self !== global.top; } catch (e) { inFrame = true; }
        function post(msg) {
            if (inFrame) { try { global.parent.postMessage(Object.assign({ __xf: 'dialog' }, msg), '*'); return true; } catch (e) { /* 跨域受限 */ } }
            return false;
        }
        return {
            inDialog: inFrame,
            close: function () { post({ action: 'close' }); },
            closeAndReload: function () { post({ action: 'reload-close' }); },
            markReload: function () { post({ action: 'reload' }); },
            toast: function (body, variant) {
                if (!post({ action: 'toast', body: String(body || ''), variant: variant || 'success' })) {
                    XFAdmin.toast({ body: String(body || ''), variant: variant || 'success' });
                }
            }
        };
    })();

    // 父页面：接收 iframe 子页的桥接消息（仅识别 __xf:'dialog' 协议，忽略其它 message）
    global.addEventListener('message', function (ev) {
        var d = ev && ev.data;
        if (!d || d.__xf !== 'dialog') return;
        if (d.action === 'toast') { XFAdmin.toast({ body: String(d.body || ''), variant: d.variant || 'success' }); return; }
        var modalEl = document.getElementById('xf-edit-modal');
        if (!modalEl) return;
        if (d.action === 'reload') modalEl.__xfNeedReload = true;
        if (d.action === 'close' || d.action === 'reload-close') {
            if (d.action === 'reload-close') modalEl.__xfNeedReload = true;
            var inst = global.bootstrap && global.bootstrap.Modal && global.bootstrap.Modal.getInstance(modalEl);
            // dispose 而非直接 remove：避免 backdrop / body.modal-open 残留
            if (inst) inst.hide(); else XFAdmin.disposeModal('xf-edit-modal');
        }
    });

    /* ==================== 多语言 i18n（misc-i18.html） ====================
     * 翻译文件：resources/assets/data/translations/{code}.json（扁平键值对）。
     * 用法：HTML 元素加 data-lang="翻译键"；Topbar languages 配置带 code 即自动接线切换。
     *   XFAdmin.i18n.set('zh')   切换语言（自动拉取 JSON、应用并记忆到 localStorage）
     *   XFAdmin.i18n.set('')     恢复页面原始文案
     *   XFAdmin.i18n.t('key')    取当前语言翻译
     *   XFAdmin.i18n.apply(root) 对新插入的 DOM 片段应用当前语言 */
    XFAdmin.i18n = {
        lang: '',
        dict: {},
        base: null, // 翻译文件目录，默认由 xfadmin.js 的 script src 自动推导，可手动覆盖
        _resolveBase: function () {
            if (this.base) return this.base;
            var s = document.querySelector('script[src*="xfadmin.js"]');
            if (s && s.src) this.base = s.src.replace(/js\/xfadmin\.js.*$/, '') + 'data/translations/';
            return this.base || '';
        },
        t: function (key) { return Object.prototype.hasOwnProperty.call(this.dict, key) ? this.dict[key] : key; },
        apply: function (root) {
            var self = this;
            Array.prototype.forEach.call((root || document).querySelectorAll('[data-lang]'), function (el) {
                var key = el.getAttribute('data-lang');
                // 首次翻译前备份原始文案，便于切回默认语言
                if (!el.hasAttribute('data-xf-i18n-orig')) el.setAttribute('data-xf-i18n-orig', el.textContent);
                if (!self.lang) { el.textContent = el.getAttribute('data-xf-i18n-orig'); return; }
                if (Object.prototype.hasOwnProperty.call(self.dict, key)) el.textContent = self.dict[key];
            });
        },
        set: function (code) {
            var self = this;
            code = String(code || '');
            try { global.localStorage.setItem('xfadmin.lang', code); } catch (e) { /* 隐私模式 */ }
            if (!code) { self.lang = ''; self.dict = {}; self.apply(); return Promise.resolve(); }
            var base = self._resolveBase();
            var langUrl = safeLink(base + encodeURIComponent(code) + '.json', '');
            if (langUrl === '') return Promise.resolve();
            return fetch(langUrl).then(function (r) {
                return r.ok ? r.json() : {};
            }).then(function (dict) {
                self.lang = code;
                self.dict = dict || {};
                self.apply();
                try { document.dispatchEvent(new CustomEvent('xf:lang-changed', { detail: { lang: code } })); } catch (e) { /* noop */ }
            }).catch(function () { /* 翻译文件缺失时保持原文 */ });
        }
    };

    // Topbar 语言菜单接线（data-lang-code）+ 启动时恢复上次语言
    document.addEventListener('click', function (e) {
        if (!e.target || typeof e.target.closest !== 'function') return;
        var item = e.target.closest('[data-lang-code]');
        if (!item) return;
        e.preventDefault();
        XFAdmin.i18n.set(item.getAttribute('data-lang-code'));
    });
    (function () {
        var saved = '';
        try { saved = global.localStorage.getItem('xfadmin.lang') || ''; } catch (e) { /* noop */ }
        if (saved && document.querySelector('[data-lang]')) {
            onReady(function () { XFAdmin.i18n.set(saved); });
        }
    })();

    /* ==================== 数字滚动计数（metrics.html 指标卡） ====================
     * 元素：<span class="xf-count" data-xf-count="368425" data-xf-decimals="0">0</span>
     * 进入视口时开始计数（IntersectionObserver），千分位分隔，支持小数位。 */
    XFAdmin.countUp = function (el, target, opts) {
        opts = opts || {};
        var decimals = Number(opts.decimals || 0);
        var duration = Number(opts.duration || 1200);
        var start = null;
        function fmt(v) {
            var parts = v.toFixed(decimals).split('.');
            parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, ',');
            return parts.join('.');
        }
        function step(ts) {
            if (!start) start = ts;
            var p = Math.min((ts - start) / duration, 1);
            // easeOutCubic 缓动，结尾减速更自然
            var eased = 1 - Math.pow(1 - p, 3);
            el.textContent = fmt(target * eased);
            if (p < 1) global.requestAnimationFrame(step);
        }
        global.requestAnimationFrame(step);
    };
    onReady(function () {
        var counters = document.querySelectorAll('[data-xf-count]');
        if (!counters.length) return;
        function run(el) {
            if (el.__xfCounted) return;
            el.__xfCounted = true;
            XFAdmin.countUp(el, parseFloat(el.getAttribute('data-xf-count')) || 0, {
                decimals: parseInt(el.getAttribute('data-xf-decimals') || '0', 10)
            });
        }
        if ('IntersectionObserver' in global) {
            var io = new IntersectionObserver(function (entries) {
                entries.forEach(function (en) { if (en.isIntersecting) { run(en.target); io.unobserve(en.target); } });
            }, { threshold: 0.3 });
            Array.prototype.forEach.call(counters, function (el) { io.observe(el); });
        } else {
            Array.prototype.forEach.call(counters, run);
        }
    });

    /* ==================== 指标卡迷你图（metrics.html，基于 ECharts） ==================== */
    XFAdmin.register('metric-chart', function (el, cfg) {
        if (!global.echarts) return;
        cfg = cfg || {};
        var color = cfg.color || '#3e60d5';
        var data = Array.isArray(cfg.data) ? cfg.data : [];
        var type = cfg.type || 'donut';
        var isRound = type === 'donut' || type === 'pie';
        el.style.width = isRound ? '76px' : '110px';
        el.style.height = isRound ? '76px' : '56px';
        var option;
        var palette = [color, '#67b7dc', '#6794dc', '#8067dc', '#c767dc', '#dc67ce'];
        if (isRound) {
            option = {
                color: palette,
                series: [{
                    type: 'pie',
                    radius: type === 'donut' ? ['62%', '92%'] : '92%',
                    label: { show: false },
                    data: data.map(function (v, i) { return { value: v, name: (cfg.labels && cfg.labels[i]) || ('项' + (i + 1)) }; })
                }],
                tooltip: { show: true, confine: true }
            };
        } else if (type === 'bar') {
            option = {
                grid: { left: 0, right: 0, top: 2, bottom: 2 },
                xAxis: { type: 'category', show: false, data: data.map(function (_, i) { return i + 1; }) },
                yAxis: { type: 'value', show: false },
                series: [{ type: 'bar', data: data, itemStyle: { color: color, borderRadius: [2, 2, 0, 0] }, barWidth: '55%' }],
                tooltip: { show: false }
            };
        } else { // area / line
            option = {
                grid: { left: 0, right: 0, top: 2, bottom: 2 },
                xAxis: { type: 'category', show: false, data: data.map(function (_, i) { return i + 1; }) },
                yAxis: { type: 'value', show: false },
                series: [{
                    type: 'line', data: data, symbol: 'none', smooth: true,
                    lineStyle: { color: color, width: 2 },
                    areaStyle: type === 'area' ? { color: color, opacity: 0.18 } : undefined
                }],
                tooltip: { show: false }
            };
        }
        var chart = global.echarts.init(el);
        chart.setOption(option);
        return chart;
    });

    /* ==================== 组织架构树（charts-apextree.html，apextree 插件） ==================== */
    XFAdmin.register('apextree', function (el, cfg) {
        if (!global.ApexTree) return;
        if (window.__xfDiyEdit) { xfDiyChartPlaceholder(el, '关系树预览', (cfg && cfg.height) || 360); return; }
        cfg = cfg || {};
        // 把扁平节点（name/role/avatar/color）转换为 apextree 期望的 {id,data,options,children} 结构
        function toNode(n, idx) {
            n = n || {};
            var node = {
                id: String(n.id != null ? n.id : 'n' + idx),
                data: { name: n.name || '', role: n.role || '', avatar: n.avatar || '' },
                options: n.color ? { nodeBGColor: '#fff', nodeBGColorHover: '#fff', borderColor: n.color } : undefined
            };
            if (Array.isArray(n.children) && n.children.length) {
                node.children = n.children.map(function (c, i) { return toNode(c, idx + '-' + i); });
            }
            return node;
        }
        var isDark = document.documentElement.getAttribute('data-bs-theme') === 'dark';
        var tree = new global.ApexTree(el, {
            contentKey: 'data',
            width: el.clientWidth || '100%',
            height: cfg.height || 500,
            nodeWidth: cfg.nodeWidth || 150,
            nodeHeight: cfg.nodeHeight || 60,
            childrenSpacing: 40,
            siblingSpacing: 24,
            direction: cfg.direction || 'top',
            enableToolbar: true,
            canvasStyle: 'border-radius:8px;background:' + (isDark ? '#1e2530' : '#f8f9fb') + ';',
            edgeColor: '#c8cdd8',
            edgeColorHover: '#3e60d5',
            nodeTemplate: function (d) {
                var avatar = d.avatar ? '<img src="' + escapeHtml(d.avatar) + '" class="rounded-circle" style="width:32px;height:32px;object-fit:cover;">' : '';
                return '<div class="d-flex align-items-center gap-2 justify-content-center h-100 px-2">' + avatar +
                    '<div class="text-start overflow-hidden"><div class="fw-semibold text-truncate fs-13">' + escapeHtml(d.name || '') + '</div>' +
                    (d.role ? '<div class="text-muted text-truncate" style="font-size:11px">' + escapeHtml(d.role) + '</div>' : '') + '</div></div>';
            }
        });
        tree.render(toNode(cfg.data, 0));
        // 登记主题热切换重建器：重新渲染即读取最新 data-bs-theme
        window.__xfApexSpecial = window.__xfApexSpecial || [];
        window.__xfApexSpecial.push({
            rebuild: function () {
                try {
                    var dark = document.documentElement.getAttribute('data-bs-theme') === 'dark';
                    tree.updateConfig({ canvasStyle: 'border-radius:8px;background:' + (dark ? '#1e2530' : '#f8f9fb') + ';' });
                    tree.render(toNode(cfg.data, 0));
                } catch (e) {}
            }
        });
        return tree;
    });

    /* ==================== 桑基图（charts-apexsankey.html，apexsankey 插件 + svg.js） ====================
     * 配置由 PHP 端 ApexSankey 组件输出：
     *   nodes: [{id,title,color?}]  edges: [{source,target,value,color?}]
     *   height / nodeWidth / toolbar / order（各列节点排序）/ options（原生图形配置透传，最高优先级）
     */
    XFAdmin.register('apexsankey', function (el, cfg) {
        if (!global.ApexSankey) return;
        if (window.__xfDiyEdit) { xfDiyChartPlaceholder(el, '桑基图预览', (cfg && cfg.height) || 400); return; }
        cfg = cfg || {};
        var isDark = document.documentElement.getAttribute('data-bs-theme') === 'dark';
        // 图形配置：内置暗色适配的默认值，cfg.options 可整体覆盖任意原生项
        var graphOpts = Object.assign({
            width: '100%',
            height: cfg.height || 400,
            nodeWidth: cfg.nodeWidth || 20,
            fontFamily: getComputedStyle(document.body).fontFamily,
            fontSize: '13px',
            fontWeight: 500,
            fontColor: isDark ? '#aab8c5' : '#5d7186',
            enableToolbar: cfg.toolbar !== false,
            canvasStyle: 'none'
        }, cfg.options || {});
        // 数据结构：{nodes, edges, options:{order}}（order 控制每一列节点的显示顺序）
        var data = { nodes: cfg.nodes || [], edges: cfg.edges || [] };
        if (cfg.order) data.options = { order: cfg.order };
        var chart = new global.ApexSankey(el, graphOpts);
        chart.render(data);
        // 登记主题热切换重建器：fontColor 随 data-bs-theme 变化
        window.__xfApexSpecial = window.__xfApexSpecial || [];
        window.__xfApexSpecial.push({
            rebuild: function () {
                try {
                    var dark = document.documentElement.getAttribute('data-bs-theme') === 'dark';
                    chart.updateConfig(Object.assign({}, graphOpts, { fontColor: dark ? '#aab8c5' : '#5d7186' }));
                    chart.render(data);
                } catch (e) {}
            }
        });
        return chart;
    });

    /* ==================== CSS 动画触发器（misc-animation.html，animate.css） ====================
     * data-xf="animate" + data-xf-animation="bounce" + data-xf-trigger="hover|click|scroll"
     * load 触发由 PHP 端直接输出动画类；此处负责 hover/click/scroll 三种延迟触发，
     * 且 animationend 后移除类，保证可重复播放。 */
    XFAdmin.register('animate', function (el, _cfg) {
        var anim = el.getAttribute('data-xf-animation') || 'bounce';
        var trigger = el.getAttribute('data-xf-trigger') || 'load';
        var cls = ['animate__animated', 'animate__' + anim];
        function play() {
            if (el.classList.contains('animate__animated')) return;
            cls.forEach(function (c) { el.classList.add(c); });
        }
        // 非无限循环时播放完移除动画类，允许再次触发
        el.addEventListener('animationend', function () {
            if (!el.classList.contains('animate__infinite')) {
                cls.forEach(function (c) { el.classList.remove(c); });
            }
        });
        if (trigger === 'hover') {
            el.addEventListener('mouseenter', play);
        } else if (trigger === 'click') {
            el.addEventListener('click', play);
        } else if (trigger === 'scroll') {
            if ('IntersectionObserver' in global) {
                var io = new IntersectionObserver(function (entries) {
                    entries.forEach(function (en) { if (en.isIntersecting) { play(); io.unobserve(en.target); } });
                }, { threshold: 0.25 });
                io.observe(el);
            } else {
                play();
            }
        }
    });

    /* ------------------------------------------------------------------
     * 倒计时 / 数字滚动 / 返回顶部
     * ------------------------------------------------------------------ */
    XFAdmin.register('countdown', function (el, cfg) {
        var labels = cfg.labels || ['天', '时', '分', '秒'];
        var expired = cfg.expired || '已结束';
        function targetMs() {
            var t = cfg.target;
            if (t === '' || t == null) return null;
            if (typeof t === 'number') return t < 1e12 ? t * 1000 : t; // 秒/毫秒自适应
            var d = Date.parse(t);
            return isNaN(d) ? null : d;
        }
        var end = targetMs();
        var nums = {};
        el.querySelectorAll('.xf-cd-num').forEach(function (n) { nums[n.getAttribute('data-u')] = n; });
        function pad(n) { return (n < 10 ? '0' : '') + n; }
        // expired 文案来自 PHP 配置（JSON.parse 后 < > 会还原为字面量），必须转义后再进 innerHTML
        function expiredHtml() { return '<span class="text-muted">' + escapeHtml(expired) + '</span>'; }
        function tick() {
            if (end == null) { el.innerHTML = expiredHtml(); return; }
            var diff = end - Date.now();
            if (diff <= 0) {
                el.innerHTML = expiredHtml();
                clearInterval(timer);
                return;
            }
            var s = Math.floor(diff / 1000);
            var d = Math.floor(s / 86400); s -= d * 86400;
            var h = Math.floor(s / 3600); s -= h * 3600;
            var m = Math.floor(s / 60); s -= m * 60;
            if (nums.d) nums.d.textContent = pad(d);
            if (nums.h) nums.h.textContent = pad(h);
            if (nums.m) nums.m.textContent = pad(m);
            if (nums.s) nums.s.textContent = pad(s);
        }
        tick();
        // 目标时间非法时不再注册定时器，避免每秒重复重写 DOM（此前该分支下定时器永不停止）
        if (end == null) return { destroy: function () {} };
        var timer = setInterval(tick, 1000);
        // 返回 destroy 钩子：元素被 AJAX 替换前可用 XFAdmin.destroy(el) / destroyWithin(root) 清理
        return { destroy: function () { clearInterval(timer); } };
    });

    XFAdmin.register('countup', function (el, cfg) {
        var value = Number(cfg.value) || 0;
        var decimals = parseInt(cfg.decimals, 10) || 0;
        var duration = parseInt(cfg.duration, 10) || 1500;
        var prefix = cfg.prefix || '', suffix = cfg.suffix || '';
        function fmt(n) {
            return prefix + (decimals > 0 ? n.toFixed(decimals) : Math.round(n).toString()) + suffix;
        }
        var rafId = null;
        function run() {
            var start = null;
            function step(ts) {
                if (start == null) start = ts;
                var p = Math.min(1, (ts - start) / duration);
                var eased = 1 - Math.pow(1 - p, 3); // easeOutCubic
                el.textContent = fmt(value * eased);
                if (p < 1) rafId = requestAnimationFrame(step);
                else el.textContent = fmt(value);
            }
            rafId = requestAnimationFrame(step);
        }
        var io = null;
        if ('IntersectionObserver' in global) {
            io = new IntersectionObserver(function (entries) {
                entries.forEach(function (en) {
                    if (en.isIntersecting) { run(); io.unobserve(en.target); }
                });
            }, { threshold: 0.2 });
            io.observe(el);
        } else { run(); }
        return {
            destroy: function () {
                if (rafId) cancelAnimationFrame(rafId);
                if (io) io.disconnect();
            }
        };
    });

    XFAdmin.register('backtotop', function (el, cfg) {
        var offset = parseInt(cfg.offset, 10) || 300;
        el.style.display = 'none';
        el.addEventListener('click', function () {
            if (global.scrollTo) global.scrollTo({ top: 0, behavior: 'smooth' });
            else global.scrollTo(0, 0);
        });
        function onScroll() {
            var y = global.pageYOffset || global.scrollY || document.documentElement.scrollTop || 0;
            el.style.display = y > offset ? 'flex' : 'none';
        }
        global.addEventListener('scroll', onScroll, { passive: true });
        onScroll();
        return { destroy: function () { global.removeEventListener('scroll', onScroll); } };
    });

    XFAdmin.register('codeCopy', function (el) {
        var block = el.closest('.xf-code-block');
        if (!block) return;
        var code = block.querySelector('code');
        var text = code ? code.textContent : '';
        function flash(msg) {
            var old = el.textContent;
            el.textContent = msg;
            setTimeout(function () { el.textContent = old; }, 1200);
        }
        function copy() {
            if (global.navigator && navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text).then(function () { flash('已复制'); }, function () { flash('复制失败'); });
            } else {
                try {
                    var ta = document.createElement('textarea');
                    ta.value = text; document.body.appendChild(ta); ta.select();
                    document.execCommand('copy'); document.body.removeChild(ta);
                    flash('已复制');
                } catch (e) { flash('复制失败'); }
            }
        }
        // 仅在用户点击复制按钮时才执行复制，避免挂载即复制（加载即把代码塞进剪贴板）的问题。
        el.addEventListener('click', copy);
    });

    /* ------------------------------------------------------------------
     * 页面加载动画（preloader）隐藏
     * ----------------------------------------------------------------
     * 结构见 Page 组件：<div id="preloader">…</div>。
     * window load 后淡出；另设 3s 兜底超时——若外部资源（字体/瓦片等）
     * 被拦截导致 load 永不触发，仍能及时移除遮罩，避免页面永久被盖住。 */
    function hidePreloader() {
        var el = document.getElementById('preloader');
        if (!el || el.dataset.xfHidden) return;
        el.dataset.xfHidden = '1';
        el.style.opacity = '0';
        el.style.transition = 'opacity .35s ease';
        setTimeout(function () { el.remove(); }, 380);
    }
    if (document.getElementById('preloader')) {
        global.addEventListener('load', hidePreloader);
        setTimeout(hidePreloader, 3000);
    }

    /* ------------------------------------------------------------------
     * 两步验证 OTP 输入：自动跳格 / 退格回退 / 粘贴填充 / 同步隐藏域
     * ---------------------------------------------------------------- */
    XFAdmin.bindTwoFactor = function (root) {
        root = root || document;
        Array.prototype.forEach.call(root.querySelectorAll('[data-xf="twoFactor"]'), function (box) {
            if (box.__xfBound) return;
            box.__xfBound = true;
            var cells = Array.prototype.slice.call(box.querySelectorAll('.xf-2fa-cell'));
            var hidden = box.querySelector('.xf-2fa-value');

            function sync() {
                if (hidden) hidden.value = cells.map(function (c) { return c.value; }).join('');
            }
            function focusFirstEmpty() {
                for (var i = 0; i < cells.length; i++) {
                    if (!cells[i].value) { cells[i].focus(); return; }
                }
                cells[cells.length - 1].focus();
            }

            box.addEventListener('input', function (e) {
                var cell = e.target;
                cell.value = (cell.value.replace(/\D/g, '')).slice(0, 1);
                var idx = cells.indexOf(cell);
                if (cell.value && idx < cells.length - 1) cells[idx + 1].focus();
                sync();
            });
            box.addEventListener('keydown', function (e) {
                var cell = e.target;
                var idx = cells.indexOf(cell);
                if (e.key === 'Backspace' && !cell.value && idx > 0) {
                    cells[idx - 1].focus();
                    cells[idx - 1].value = '';
                    sync();
                }
                if (e.key === 'ArrowLeft' && idx > 0) cells[idx - 1].focus();
                if (e.key === 'ArrowRight' && idx < cells.length - 1) cells[idx + 1].focus();
            });
            box.addEventListener('paste', function (e) {
                e.preventDefault();
                var text = (e.clipboardData || global.clipboardData).getData('text').replace(/\D/g, '').slice(0, cells.length);
                for (var i = 0; i < cells.length; i++) cells[i].value = text[i] || '';
                if (text.length) cells[Math.min(text.length, cells.length) - 1].focus();
                sync();
            });
            if (box.hasAttribute('data-xf-autofocus')) focusFirstEmpty();
        });
    };

    /* ------------------------------------------------------------------
     * 数量步进器：+/- 调整，含 min/max/step 边界
     * ---------------------------------------------------------------- */
    XFAdmin.bindQtyStepper = function (root) {
        root = root || document;
        Array.prototype.forEach.call(root.querySelectorAll('[data-xf="qtyStepper"]'), function (box) {
            if (box.__xfBound) return;
            box.__xfBound = true;
            var input = box.querySelector('.xf-qty-input');
            var min = parseInt(box.getAttribute('data-min'), 10) || 0;
            var max = parseInt(box.getAttribute('data-max'), 10) || 9999;
            var step = parseInt(box.getAttribute('data-step'), 10) || 1;

            function clamp(v) { return Math.max(min, Math.min(max, v)); }
            box.addEventListener('click', function (e) {
                if (e.target.closest('.xf-qty-inc')) {
                    input.value = clamp((parseInt(input.value, 10) || min) + step);
                } else if (e.target.closest('.xf-qty-dec')) {
                    input.value = clamp((parseInt(input.value, 10) || min) - step);
                }
            });
            input.addEventListener('change', function () {
                input.value = clamp(parseInt(input.value, 10) || min);
            });
        });
    };

    /* ------------------------------------------------------------------
     * 发票打印按钮：仅打印目标区域（无目标则整页）
     * ---------------------------------------------------------------- */
    XFAdmin.bindInvoicePrint = function (root) {
        root = root || document;
        Array.prototype.forEach.call(root.querySelectorAll('[data-xf="print"]'), function (btn) {
            if (btn.__xfBound) return;
            btn.__xfBound = true;
            btn.addEventListener('click', function () {
                // 目标选择器由 PHP 经 data-xf-config='{"target":"#id"}' 下发（组件本身没有 data-target 属性）；
                // data-target 仅作为向后兼容的兜底读法。
                var t = btn.getAttribute('data-target') || '';
                if (!t) {
                    try {
                        var c = JSON.parse(btn.getAttribute('data-xf-config') || '{}');
                        t = (c && c.target) || '';
                    } catch (e) { t = ''; }
                }
                var node = null;
                if (t) {
                    try { node = document.querySelector(t); } catch (e) { node = null; }
                }
                function cleanup() {
                    if (node) node.classList.remove('xf-invoice-print-area');
                    document.body.classList.remove('xf-printing');
                    global.removeEventListener('afterprint', cleanup);
                }
                if (node) {
                    node.classList.add('xf-invoice-print-area');
                    // 打印作用域标记：只有本按钮触发的打印才启用「仅打印目标区域」规则，
                    // 避免用户直接 Ctrl+P 时整页被隐藏（见 xfadmin.css 的 @media print）
                    document.body.classList.add('xf-printing');
                    global.addEventListener('afterprint', cleanup);
                    setTimeout(cleanup, 3000);
                }
                global.print();
            });
        });
    };

    /* ------------------------------------------------------------------
     * 数据源切换器：在同一区块内切换多个面板（tabs/pills 语义）
     * ---------------------------------------------------------------- */
    XFAdmin.register('dataSourceSwitcher', function (el, cfg) {
        cfg = cfg || {};
        var buttons = el.querySelectorAll('[data-xf-dsw-key]');
        var panes = el.querySelectorAll('.tab-pane');
        function activate(key) {
            Array.prototype.forEach.call(buttons, function (btn) {
                var on = btn.getAttribute('data-xf-dsw-key') === key;
                btn.classList.toggle('active', on);
                btn.setAttribute('aria-selected', on ? 'true' : 'false');
            });
            Array.prototype.forEach.call(panes, function (pane) {
                var on = pane.id === 'ds-pane-' + key || pane.id === (cfg.prefix || 'ds') + '-pane-' + key || pane.getAttribute('data-pane-key') === key;
                pane.classList.toggle('show', on);
                pane.classList.toggle('active', on);
            });
        }
        Array.prototype.forEach.call(buttons, function (btn) {
            btn.addEventListener('click', function () {
                activate(btn.getAttribute('data-xf-dsw-key'));
            });
        });
        // 初始激活
        if (cfg.active != null) activate(String(cfg.active));
        return null;
    });

    /* ----------------------------------------------------------------
     * rowActions（行操作 AJAX 通用行为）
     * ----------------------------------------------------------------
     * 把「确认 → POST(CSRF) → toast → 重载表格」这一在后台列表里高度重复的交互
     * 收敛为声明式 widget。业务按钮只需声明：
     *   <button data-xf-row-action data-url="..." data-confirm="..." data-label="...">
     * 即可，无需在每个控制器内联大段 JS。
     *
     * 也可通过 [data-xf="rowActions"] 容器统一配置：
     *   cfg = { selector:'.btn-op', table:'#tableId', confirmDelete:'...', deleteClass:'btn-del',
     *           statusTpl:'确认改为%s？', okText:'操作成功', failText:'操作失败' }
     *
     * 事件契约：
     *  - 点击按钮：若带 data-confirm 则 window.confirm；否则用容器 deleteClass/statusTpl 推断；
     *  - 请求 POST 携带页面 _token（或 cfg.token），头 X-Requested-With；
     *  - 响应 success 判定：HTTP 2xx 且 body.code 为 0/200/缺省；
     *  - 成功后派发 xf:row-action-success 并重载表格（table 配置或 btn.data('table')）。
     *
     * 绑定方式：采用 document 级事件委托，天然支持 DataTables 等异步渲染出的行按钮。
     * 此前实现在 widget 初始化时遍历 el 内已有按钮绑定，并监听 xf-datatable-drawn
     * 事件重绑；但该事件在服务端表格场景下从未派发，导致异步渲染的按钮永远无法点击。
     * 事件委托不依赖任何重绘事件，动态插入的按钮同样即时生效。
     */
    XFAdmin.register('rowActions', function (el, cfg) {
        cfg = cfg || {};
        var selector = cfg.selector || '[data-xf-row-action]';

        function responseOk(res) {
            return res && (res.code === 0 || res.code === 200 || res.code === undefined);
        }
        function toast(message, ok) {
            if (XFAdmin.toast) XFAdmin.toast({ body: message, variant: ok ? 'success' : 'danger' });
            else if (XFAdmin.adminToast) XFAdmin.adminToast(message, ok ? 'success' : 'error');
            else window.alert(message);
        }
        function reloadTable(tableSel) {
            var sel = tableSel || cfg.table || '';
            if (!sel) return;
            if (window.jQuery && window.jQuery.fn.dataTable) {
                var table = window.jQuery(sel);
                if (table.length && window.jQuery.fn.dataTable.isDataTable(table[0])) {
                    table.DataTable().ajax.reload(null, false);
                }
            } else if (window.XFAdmin && XFAdmin.reloadTable) {
                XFAdmin.reloadTable(sel);
            }
        }
        function csrfToken() {
            if (cfg.token) return cfg.token;
            var field = document.querySelector('input[name="_token"]');
            return field ? field.value : '';
        }

        // document 级事件委托：closest() 兼容按钮内的图标 / span 子元素点击；
        // 不依赖 draw 事件，动态渲染按钮即时生效。
        function onClick(event) {
            var btn = event.target && event.target.closest ? event.target.closest(selector) : null;
            if (!btn || !document.contains(btn)) return;
            var url = btn.getAttribute('data-url') || btn.dataset.url;
            if (!url || btn.disabled) return;
            var isDelete = btn.classList.contains(cfg.deleteClass || '') || btn.dataset.action === 'delete';
            var confirmText = btn.getAttribute('data-confirm') || btn.dataset.confirm;
            if (!confirmText) {
                if (isDelete) confirmText = cfg.confirmDelete || '确认删除该记录？删除后不可恢复。';
                else if (cfg.statusTpl) confirmText = cfg.statusTpl.replace('%s', btn.dataset.label || '变更状态');
            }
            if (confirmText && !window.confirm(confirmText)) return;

            // 统一走 XFAdmin.request：自动 CSRF、同源校验与 JSON 解析，
            // 避免裸 fetch 接受任意 data-url 造成请求伪造/外带。
            var payload = {};
            payload[cfg.tokenName || '_token'] = csrfToken();
            Object.keys(btn.dataset).forEach(function (key) {
                if (key.indexOf('param') === 0 && key.length > 5) {
                    payload[key.slice(5, 6).toLowerCase() + key.slice(6)] = btn.dataset[key];
                }
            });
            btn.disabled = true;
            XFAdmin.request(url, { method: 'POST', data: payload, silent: true }).then(function (result) {
                btn.disabled = false;
                var ok = result.ok && responseOk(result.data);
                var message = (result.data && result.data.message)
                    || (ok ? (cfg.okText || '操作成功') : (cfg.failText || '操作失败'));
                toast(message, ok);
                if (ok) {
                    reloadTable(btn.dataset.table);
                    document.dispatchEvent(new CustomEvent('xf:row-action-success', {
                        detail: { button: btn, url: url, data: result.data }
                    }));
                }
            });
        }

        document.addEventListener('click', onClick);
        return {
            destroy: function () {
                document.removeEventListener('click', onClick);
            }
        };
    });

    /* ----------------------------------------------------------------
     * adminBehaviors（后台通用行为套件）
     * ----------------------------------------------------------------
     * 把「退出登录 / 刷新系统缓存 / 可视化图标选择器 / 主题与语言持久化」
     * 四类后台通用交互收拢到包内，业务层只需渲染一个声明式节点：
     *   <div data-xf="adminBehaviors" data-xf-config='{...json...}'></div>
     * 由 PHP 组件 zxf\XfAdmin\Components\Layout\AdminBehaviors 生成，
     * 控制器 / 布局服务不再内联任何 <script>。
     *
     * cfg 结构：
     *   logout:    { selector, url, token, method? }              退出登录（POST + CSRF 动态表单）
     *   refresh:   { selector, url, token, toastSelector? }       刷新缓存（AJAX POST + toast）
     *   iconPicker:{ trigger, url, inputTarget, previewSelector?, batch? }  图标选择器浮层
     *   theme:     { storageKey, langKey }                        主题 / 语言持久化（可选，默认键名）
     */
    XFAdmin.register('adminBehaviors', function (el, cfg) {
        cfg = cfg || {};
        var cleanups = [];

        /* ---- 轻量 toast（无第三方依赖，供刷新缓存使用） ---- */
        function toast(msg, type, opts) {
            opts = opts || {};
            type = type || 'info';
            var colors = { success: '#16a34a', error: '#dc2626', info: '#2563eb', loading: '#2563eb', warning: '#d97706' };
            var boxId = opts.id || 'xf-admin-toast';
            var old = document.getElementById(boxId);
            if (old) old.remove();
            var box = document.createElement('div');
            box.id = boxId;
            box.setAttribute('role', 'status');
            box.setAttribute('aria-live', 'polite');
            box.style.cssText = 'position:fixed;top:20px;right:20px;z-index:99999;max-width:340px;'
                + 'padding:12px 16px;border-radius:8px;color:#fff;font-size:14px;line-height:1.5;'
                + 'box-shadow:0 8px 24px rgba(0,0,0,.18);background:' + (colors[type] || colors.info)
                + ';opacity:0;transition:opacity .25s ease;';
            box.textContent = msg;
            document.body.appendChild(box);
            requestAnimationFrame(function () { box.style.opacity = '1'; });
            if (type !== 'loading') {
                setTimeout(function () {
                    box.style.opacity = '0';
                    setTimeout(function () { if (box.parentNode) box.remove(); }, 280);
                }, opts.duration || 2600);
            }
            return box;
        }
        XFAdmin.adminToast = toast; // 暴露给业务：XFAdmin.adminToast('保存成功','success')

        /* ---- 1. 退出登录：事件委托拦截点击 → 动态提交带 CSRF 的 POST 表单 ---- */
        if (cfg.logout && cfg.logout.url) {
            var logoutCfg = cfg.logout;
            var onLogout = function (e) {
                var target = e.target && e.target.closest ? e.target.closest(logoutCfg.selector || '.js-admin-logout') : null;
                if (!target) return;
                e.preventDefault();
                var form = document.createElement('form');
                form.method = String(logoutCfg.method || 'POST').toUpperCase();
                form.action = logoutCfg.url;
                form.style.display = 'none';
                if (logoutCfg.token) {
                    var input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = logoutCfg.tokenName || '_token';
                    input.value = logoutCfg.token;
                    form.appendChild(input);
                }
                document.body.appendChild(form);
                form.submit();
            };
            document.addEventListener('click', onLogout);
            cleanups.push(function () { document.removeEventListener('click', onLogout); });
        }

        /* ---- 2. 刷新系统缓存：AJAX POST + toast，busy 防重复 ---- */
        if (cfg.refresh && cfg.refresh.url) {
            var refreshCfg = cfg.refresh;
            var onRefresh = function (e) {
                var target = e.target && e.target.closest ? e.target.closest(refreshCfg.selector || '.js-admin-refresh-cache') : null;
                if (!target) return;
                e.preventDefault();
                if (target.dataset.busy === '1') return;
                target.dataset.busy = '1';
                var loadingToast = toast('正在刷新系统缓存…', 'loading', { id: 'xf-cache-toast' });
                var done = function (ok, message) {
                    target.dataset.busy = '0';
                    if (loadingToast && loadingToast.parentNode) loadingToast.remove();
                    toast(message, ok ? 'success' : 'error');
                };
                var payload = {};
                payload[refreshCfg.tokenName || '_token'] = refreshCfg.token || '';
                XFAdmin.request(refreshCfg.url, { method: 'POST', data: payload }).then(function (result) {
                    var data = result.data || {};
                    done(result.ok, (data && data.message) ? data.message : (result.ok ? '系统缓存已刷新' : '刷新失败'));
                });
            };
            document.addEventListener('click', onRefresh);
            cleanups.push(function () { document.removeEventListener('click', onRefresh); });
        }

        /* ---- 3. 可视化图标选择器：拉取图标列表 → 自建浮层 → 搜索/分批/回填 ---- */
        if (cfg.iconPicker && cfg.iconPicker.url) {
            var ipCfg = cfg.iconPicker;
            var BATCH = ipCfg.batch || 900;
            var ICONS = null;
            var TARGET = null;
            var state = { list: [], offset: 0, keyword: '' };

            // 关闭 Bootstrap 模态框焦点陷阱，允许浮层搜索框在嵌套弹窗内输入
            try {
                if (window.bootstrap && bootstrap.Modal && bootstrap.Modal.prototype._enforceFocus) {
                    bootstrap.Modal.prototype._enforceFocus = function () {};
                }
            } catch (err) {}

            function hostEl() {
                return document.querySelector('.modal.show') || document.querySelector('.modal') || document.body;
            }
            function ensureIcons(cb) {
                if (ICONS) { cb(ICONS); return; }
                // 图标数据源必须是同源地址，否则拒绝请求，避免配置注入外带管理员 Cookie
                var iconUrl = safeRedirect(ipCfg.url);
                if (iconUrl === '') { ICONS = []; cb(ICONS); return; }
                XFAdmin.request(iconUrl, { method: 'GET' }).then(function (result) {
                    var res = result.ok ? (result.data || {}) : {};
                    ICONS = (res && res.data) ? res.data : [];
                    cb(ICONS);
                });
            }
            function modalEl() { return document.getElementById('xf-icon-modal'); }
            function hideModal() { var m = modalEl(); if (m) m.style.display = 'none'; }
            function buildModal() {
                var exist = modalEl();
                if (exist) return exist;
                var overlay = document.createElement('div');
                overlay.id = 'xf-icon-modal';
                overlay.setAttribute('role', 'dialog');
                overlay.setAttribute('aria-modal', 'true');
                overlay.setAttribute('aria-label', '选择图标');
                overlay.style.cssText = 'position:absolute;inset:0;z-index:1080;display:none;'
                    + 'background:rgba(0,0,0,.5);font-family:var(--ins-font-sans,-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,"Helvetica Neue",Arial,sans-serif)';
                overlay.innerHTML = ''
                    + '<div style="position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);'
                    + 'width:92%;max-width:760px;max-height:84vh;background:var(--bs-body-bg,#fff);color:var(--bs-body-color,#333);'
                    + 'border-radius:10px;display:flex;flex-direction:column;overflow:hidden;box-shadow:0 16px 48px rgba(0,0,0,.25)">'
                    +   '<div style="padding:.75rem 1rem;border-bottom:1px solid var(--bs-border-color,#eee);display:flex;gap:.5rem;align-items:center">'
                    +     '<input type="text" class="form-control" data-xf-icon-search placeholder="搜索图标，如 settings、user、chart…" style="flex:1" aria-label="搜索图标">'
                    +     '<button type="button" class="btn btn-sm btn-light" data-xf-icon-close>关闭</button></div>'
                    +   '<div data-xf-icon-grid style="padding:1rem;overflow:auto;display:grid;grid-template-columns:repeat(auto-fill,minmax(78px,1fr));gap:.5rem;align-content:start"></div>'
                    +   '<div style="padding:.5rem 1rem;border-top:1px solid var(--bs-border-color,#eee);color:var(--bs-secondary-color,#888);font-size:.8rem;display:flex;justify-content:space-between;align-items:center;gap:.5rem">'
                    +     '<span data-xf-icon-count></span>'
                    +     '<button type="button" class="btn btn-sm btn-soft-primary d-none" data-xf-icon-more>加载更多</button></div>'
                    + '</div>';
                hostEl().appendChild(overlay);
                overlay.addEventListener('click', function (e) { if (e.target === overlay) hideModal(); });
                overlay.querySelector('[data-xf-icon-close]').addEventListener('click', hideModal);
                overlay.querySelector('[data-xf-icon-more]').addEventListener('click', function () { renderGrid(state.keyword, false); });
                overlay.querySelector('[data-xf-icon-search]').addEventListener('input', function () { renderGrid(this.value.trim().toLowerCase(), true); });
                return overlay;
            }
            function makeIconBtn(cls) {
                var name = cls.replace(/^ti\s+ti-/, '').replace(/^ti-/, '');
                var btn = document.createElement('button');
                btn.type = 'button';
                btn.title = name;
                btn.setAttribute('data-icon', cls);
                btn.style.cssText = 'display:flex;flex-direction:column;align-items:center;gap:.3rem;padding:.5rem .2rem;'
                    + 'border:1px solid var(--bs-border-color,#eee);border-radius:8px;background:var(--bs-tertiary-bg,#fff);'
                    + 'color:var(--bs-body-color,#333);cursor:pointer;transition:border-color .15s,background .15s';
                btn.innerHTML = '<i class="' + escapeHtml(cls) + '" style="font-size:1.6rem;line-height:1;color:var(--bs-body-color,#333)"></i>'
                    + '<span style="font-size:.6rem;color:var(--bs-secondary-color,#888);word-break:break-all;text-align:center;line-height:1.2">' + escapeHtml(name) + '</span>';
                btn.addEventListener('mouseenter', function () { this.style.borderColor = '#6366f1'; this.style.background = 'rgba(99,102,241,.12)'; });
                btn.addEventListener('mouseleave', function () { this.style.borderColor = 'var(--bs-border-color,#eee)'; this.style.background = 'var(--bs-tertiary-bg,#fff)'; });
                btn.addEventListener('click', function () {
                    var target = TARGET ? (TARGET.nodeType === 1 ? TARGET : safeQuery(TARGET)) : null;
                    if (target) {
                        target.value = cls;
                        target.dispatchEvent(new Event('input', { bubbles: true }));
                        if (ipCfg.previewSelector) {
                            var prev = safeQuery(ipCfg.previewSelector);
                            if (prev) prev.className = cls;
                        }
                    }
                    hideModal();
                });
                return btn;
            }
            function renderGrid(keyword, reset) {
                var m = modalEl();
                if (!m) return;
                var grid = m.querySelector('[data-xf-icon-grid]');
                var count = m.querySelector('[data-xf-icon-count]');
                var more = m.querySelector('[data-xf-icon-more]');
                if (!ICONS) { grid.innerHTML = '<div class="text-muted">加载中…</div>'; return; }
                var list = keyword ? ICONS.filter(function (c) { return c.toLowerCase().indexOf(keyword) > -1; }) : ICONS;
                if (reset) { state = { list: list, offset: 0, keyword: keyword }; grid.innerHTML = ''; }
                var shown = Math.min(state.offset + BATCH, state.list.length);
                var frag = document.createDocumentFragment();
                for (var i = state.offset; i < shown; i++) frag.appendChild(makeIconBtn(state.list[i]));
                grid.appendChild(frag);
                state.offset = shown;
                count.textContent = '共 ' + list.length + ' 个图标' + (keyword ? '（筛选：“' + keyword + '”）' : '（输入关键字可检索全部图标）');
                if (state.offset < state.list.length) {
                    more.classList.remove('d-none');
                    more.textContent = '加载更多（剩余 ' + (state.list.length - state.offset) + '）';
                } else {
                    more.classList.add('d-none');
                }
            }
            function showModal(target) {
                TARGET = target || ipCfg.inputTarget || '#menu-icon-input';
                var m = buildModal();
                m.style.display = 'block';
                renderGrid('', true);
                var s = m.querySelector('[data-xf-icon-search]');
                s.value = '';
                setTimeout(function () { s.focus(); }, 60);
            }
            var onPickerClick = function (e) {
                var trigger = e.target && e.target.closest ? e.target.closest(ipCfg.trigger || '.js-icon-picker') : null;
                if (!trigger) return;
                e.preventDefault();
                var target = (window.jQuery && window.jQuery(trigger).data('target')) || trigger.getAttribute('data-target') || ipCfg.inputTarget || '#menu-icon-input';
                ensureIcons(function () { showModal(target); });
            };
            document.addEventListener('click', onPickerClick);
            cleanups.push(function () { document.removeEventListener('click', onPickerClick); });
            // 输入框手动输入时同步预览
            if (ipCfg.previewSelector && ipCfg.inputTarget) {
                var onPreview = function (e) {
                    var matched = false;
                    if (e.target && e.target.matches) {
                        try { matched = e.target.matches(ipCfg.inputTarget); } catch (error) { matched = false; }
                    }
                    if (matched) {
                        var prev = safeQuery(ipCfg.previewSelector);
                        if (prev) prev.className = XFAdmin.iconClass(e.target.value) || 'ti ti-circle';
                    }
                };
                document.addEventListener('input', onPreview);
                cleanups.push(function () { document.removeEventListener('input', onPreview); });
            }
            var onEsc = function (e) {
                if (e.key === 'Escape' || e.keyCode === 27) {
                    var m = modalEl();
                    if (m && m.style.display === 'block') {
                        e.preventDefault();
                        e.stopImmediatePropagation();
                        hideModal();
                    }
                }
            };
            document.addEventListener('keydown', onEsc, true);
            cleanups.push(function () { document.removeEventListener('keydown', onEsc, true); });
        }

        /* ---- 4. 主题 / 语言持久化：MutationObserver + i18n 事件 ---- */
        if (cfg.theme !== false) {
            var themeCfg = cfg.theme || {};
            var storageKey = themeCfg.storageKey || 'xf_admin_theme';
            var langKey = themeCfg.langKey || 'xf_admin_lang';
            try {
                var observer = new MutationObserver(function (muts) {
                    muts.forEach(function (m) {
                        if (m.attributeName === 'data-bs-theme') {
                            var v = document.documentElement.getAttribute('data-bs-theme');
                            try { localStorage.setItem(storageKey, v); } catch (e) {}
                        }
                    });
                });
                observer.observe(document.documentElement, { attributes: true, attributeFilter: ['data-bs-theme'] });
                cleanups.push(function () { observer.disconnect(); });
                var onLang = function (e) {
                    var code = e && e.detail ? e.detail.lang : '';
                    if (code) { try { localStorage.setItem(langKey, code); } catch (err) {} }
                };
                document.addEventListener('xf:lang-changed', onLang);
                cleanups.push(function () { document.removeEventListener('xf:lang-changed', onLang); });
            } catch (err) {}
        }

        // 返回带 destroy 的实例，供 XFAdmin.destroy / SPA 卸载时清理全局监听
        return {
            destroy: function () { cleanups.forEach(function (fn) { try { fn(); } catch (e) {} }); }
        };
    });

    /* ------------------------------------------------------------------
     * 图标集搜索 XFAdmin.bindIconSet(root)
     * 事件委派替代内联 oninput，兼容严格 CSP 与动态插入
     * ------------------------------------------------------------------ */
    XFAdmin.bindIconSet = function (root) {
        root = root || document;
        if (root.__xfIconSetBound) return;
        root.__xfIconSetBound = true;
        root.addEventListener('input', function (event) {
            var input = event.target;
            if (!input || !input.matches || !input.matches('[data-xf-icon-search]')) return;
            var list = document.getElementById(input.getAttribute('data-xf-icon-search'));
            if (!list) return;
            var keyword = String(input.value || '').trim().toLowerCase();
            Array.prototype.forEach.call(list.querySelectorAll('.xf-icon-card'), function (card) {
                var names = Array.prototype.slice.call(card.querySelectorAll('.xf-icon-name'));
                var text = names.map(function (node) { return node.textContent || ''; }).join(' ').toLowerCase();
                card.style.display = keyword === '' || text.indexOf(keyword) > -1 ? '' : 'none';
            });
        });
    };

    /* ------------------------------------------------------------------
     * 树形视图 XFAdmin.bindTreeView(root)
     *
     * 事件委派：展开/折叠、方向键导航、复选框父子级联（含 indeterminate），
     * 兼容 AJAX 动态插入的 .xf-tree 与多次 boot。
     * ------------------------------------------------------------------ */
    XFAdmin.bindTreeView = function (root) {
        root = root || document;
        if (root.__xfTreeBound) return;
        root.__xfTreeBound = true;

        var toggleNode = function (node) {
            var btn = node.querySelector(':scope > .xf-tree-row > [data-xf-tree-toggle]');
            var group = node.querySelector(':scope > .xf-tree-children');
            if (!btn || !group) return;
            var expanded = btn.getAttribute('aria-expanded') === 'true';
            var next = !expanded;
            btn.setAttribute('aria-expanded', next ? 'true' : 'false');
            var icon = btn.querySelector('i');
            if (icon) icon.className = 'ti ' + (next ? 'ti-chevron-down' : 'ti-chevron-right');
            group.hidden = !next;
            var labelEl = node.querySelector(':scope > .xf-tree-row > .xf-tree-label');
            if (labelEl) {
                var label = labelEl.textContent || '';
                btn.setAttribute('aria-label', (next ? '折叠：' : '展开：') + label);
            }
        };

        var syncAncestors = function (leaf) {
            var parent = leaf.closest('.xf-tree-node');
            while (parent) {
                var parentLeaf = parent.querySelector(':scope > .xf-tree-row > .xf-tree-leaf');
                if (parentLeaf && !parentLeaf.disabled) {
                    var leaves = Array.prototype.slice.call(parent.querySelectorAll('.xf-tree-leaf'));
                    var checked = 0;
                    leaves.forEach(function (item) { if (item.checked) checked++; });
                    parentLeaf.checked = checked === leaves.length && leaves.length > 0;
                    parentLeaf.indeterminate = checked > 0 && checked < leaves.length;
                }
                parent = parent.parentElement ? parent.parentElement.closest('.xf-tree-node') : null;
            }
        };

        var visibleRows = function (tree) {
            return Array.prototype.slice.call(tree.querySelectorAll('.xf-tree-node > .xf-tree-row'))
                .filter(function (row) { return !row.closest('[hidden]'); });
        };

        root.addEventListener('click', function (event) {
            var btn = event.target && event.target.closest ? event.target.closest('[data-xf-tree-toggle]') : null;
            if (!btn) return;
            var node = btn.closest('.xf-tree-node');
            if (!node || !btn.closest('.xf-tree')) return;
            event.preventDefault();
            toggleNode(node);
        });

        root.addEventListener('change', function (event) {
            var leaf = event.target;
            if (!leaf || !leaf.matches || !leaf.matches('.xf-tree-leaf')) return;
            var node = leaf.closest('.xf-tree-node');
            if (!node) return;
            node.querySelectorAll('.xf-tree-leaf').forEach(function (child) {
                if (!child.disabled) child.checked = leaf.checked;
            });
            syncAncestors(leaf);
        });

        root.addEventListener('keydown', function (event) {
            var tree = event.target && event.target.closest ? event.target.closest('.xf-tree') : null;
            if (!tree) return;
            var row = event.target.closest('.xf-tree-node > .xf-tree-row');
            if (!row) return;
            var node = row.closest('.xf-tree-node');
            var rows = visibleRows(tree);
            var index = rows.indexOf(row);
            var key = event.key;

            if (key === 'ArrowDown' || key === 'ArrowUp') {
                var target = rows[index + (key === 'ArrowDown' ? 1 : -1)];
                if (target) {
                    event.preventDefault();
                    target.focus();
                }
            } else if (key === 'ArrowRight') {
                var toggle = row.querySelector(':scope > [data-xf-tree-toggle]');
                if (toggle && toggle.getAttribute('aria-expanded') === 'false') {
                    event.preventDefault();
                    toggleNode(node);
                } else if (toggle) {
                    var childRow = node.querySelector(':scope > .xf-tree-children > .xf-tree-node > .xf-tree-row');
                    if (childRow) { event.preventDefault(); childRow.focus(); }
                }
            } else if (key === 'ArrowLeft') {
                var openToggle = row.querySelector(':scope > [data-xf-tree-toggle]');
                if (openToggle && openToggle.getAttribute('aria-expanded') === 'true') {
                    event.preventDefault();
                    toggleNode(node);
                } else {
                    var parentRow = node.parentElement && node.parentElement.closest('.xf-tree-node');
                    if (parentRow) {
                        var parentNodeRow = parentRow.querySelector(':scope > .xf-tree-row');
                        if (parentNodeRow) { event.preventDefault(); parentNodeRow.focus(); }
                    }
                }
            } else if (key === 'Enter' || key === ' ') {
                var link = row.querySelector(':scope > .xf-tree-label');
                if (link && link.tagName === 'A') {
                    event.preventDefault();
                    link.click();
                } else if (key === ' ') {
                    var selfToggle = row.querySelector(':scope > [data-xf-tree-toggle]');
                    if (selfToggle) { event.preventDefault(); toggleNode(node); }
                }
            }
        });

        // 第一行获得 roving tabindex，其余行通过方向键到达
        root.querySelectorAll('.xf-tree').forEach(function (tree) {
            if (!tree.querySelector('.xf-tree-row[tabindex="0"]')) {
                var first = tree.querySelector('.xf-tree-node > .xf-tree-row');
                if (first) first.setAttribute('tabindex', '0');
            }
            tree.querySelectorAll('.xf-tree-node > .xf-tree-row').forEach(function (row) {
                if (row.getAttribute('tabindex') !== '0') row.setAttribute('tabindex', '-1');
            });
            tree.addEventListener('focusin', function (event) {
                var focusedRow = event.target && event.target.closest ? event.target.closest('.xf-tree-node > .xf-tree-row') : null;
                if (!focusedRow || focusedRow.getAttribute('tabindex') === '0') return;
                tree.querySelectorAll('.xf-tree-row[tabindex="0"]').forEach(function (old) { old.setAttribute('tabindex', '-1'); });
                focusedRow.setAttribute('tabindex', '0');
            });
        });
    };

    /* ------------------------------------------------------------------
     * 顶部搜索统一交互 XFAdmin.bindTopbarSearch()
     *
     * 覆盖 Topbar / TopNav 各布局模式的 [data-xf-topbar-search]：
     *  1. 事件委派绑定 submit，兼容 AJAX 动态插入，重复 boot 不叠加监听
     *  2. 已配置 search_action：保留原生 GET/POST 提交
     *  3. 未配置 search_action：派发可取消的 xf:topbar-search 事件供业务接管；
     *     若业务未接管，则同步到页面首个 DataTable 统一搜索面板并提交
     *  4. Ctrl/Cmd + K：优先唤起模态搜索，否则聚焦当前可见的内联搜索框
     * ------------------------------------------------------------------ */
    XFAdmin.bindTopbarSearch = function () {
        if (XFAdmin._topbarSearchBound) return;
        XFAdmin._topbarSearchBound = true;

        var createSearchEvent = function (detail) {
            try {
                return new CustomEvent('xf:topbar-search', { bubbles: true, cancelable: true, detail: detail });
            } catch (error) {
                var legacy = document.createEvent('CustomEvent');
                legacy.initCustomEvent('xf:topbar-search', true, true, detail);
                return legacy;
            }
        };

        var focusSearchInput = function (form) {
            if (!form) return;
            var input = form.querySelector('input[type="search"]') || form.querySelector('input[type="text"]');
            if (!input) return;
            input.focus();
            if (typeof input.select === 'function') input.select();
        };

        var syncToDataTable = function (keyword) {
            var searchForm = document.querySelector('.xf-dt-search-panel form[data-xf-search-form], .xf-dt-search-panel form');
            if (!searchForm) return false;
            var field = searchForm.querySelector('[data-xf-search]') || searchForm.querySelector('input[type="search"]');
            if (!field) return false;
            field.value = keyword;
            // 通过原生 submit 事件复用 bindSearchPanel 的唯一提交入口，避免绕过采集逻辑
            if (typeof searchForm.requestSubmit === 'function') {
                searchForm.requestSubmit();
            } else {
                searchForm.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
            }
            return true;
        };

        var bindForm = function (form) {
            if (form.__xfTopbarSearchBound) return;
            form.__xfTopbarSearchBound = true;
            form.addEventListener('submit', function (event) {
                var input = form.querySelector('input[type="search"]') || form.querySelector('input[type="text"]');
                var keyword = input ? String(input.value || '').trim() : '';
                var name = input && input.name ? input.name : 'search';
                // 配置了 action 时走原生表单提交；由 safeUrl 保证动作地址安全
                if (form.getAttribute('action')) return;
                event.preventDefault();
                var searchEvent = createSearchEvent({ keyword: keyword, name: name, form: form, input: input });
                var accepted = form.dispatchEvent(searchEvent);
                if (!accepted || searchEvent.defaultPrevented) return;
                if (keyword !== '') syncToDataTable(keyword);
            });
        };

        // 委派绑定：boot() 与后续局部刷新插入的表单都会被一次性接管
        document.addEventListener('submit', function (event) {
            var form = event.target;
            if (form && form.matches && form.matches('[data-xf-topbar-search]')) {
                bindForm(form);
            }
        }, true);

        // 同页所有已存在的顶部搜索表单立即绑定（含隐藏的移动端副本）
        Array.prototype.forEach.call(document.querySelectorAll('[data-xf-topbar-search]'), bindForm);

        var openSearchByHotkey = function (event) {
            var hotkey = String(event.key || '').toLowerCase();
            var isHotkey = (event.ctrlKey || event.metaKey) && hotkey === 'k';
            if (!isHotkey || event.altKey) return;

            var trigger = document.querySelector('[data-xf-search-hotkey][data-bs-target]');
            if (trigger) {
                var targetSel = trigger.getAttribute('data-bs-target');
                var modalEl = targetSel ? safeQuery(targetSel) : null;
                event.preventDefault();
                if (modalEl && global.bootstrap && global.bootstrap.Modal) {
                    global.bootstrap.Modal.getOrCreateInstance(modalEl).show();
                    modalEl.addEventListener('shown.bs.modal', function () { focusSearchInput(modalEl); }, { once: true });
                } else if (modalEl) {
                    modalEl.classList.add('show');
                    modalEl.style.display = 'block';
                    modalEl.setAttribute('aria-hidden', 'false');
                    focusSearchInput(modalEl);
                } else {
                    trigger.click();
                }
                return;
            }

            var modalForm = document.querySelector('.modal [data-xf-topbar-search]');
            if (modalForm) {
                var parentModal = modalForm.closest('.modal');
                event.preventDefault();
                if (parentModal && global.bootstrap && global.bootstrap.Modal) {
                    global.bootstrap.Modal.getOrCreateInstance(parentModal).show();
                    parentModal.addEventListener('shown.bs.modal', function () { focusSearchInput(modalForm); }, { once: true });
                } else if (parentModal) {
                    parentModal.classList.add('show');
                    parentModal.style.display = 'block';
                    parentModal.setAttribute('aria-hidden', 'false');
                    focusSearchInput(modalForm);
                }
                return;
            }

            var forms = document.querySelectorAll('[data-xf-topbar-search]');
            for (var index = 0; index < forms.length; index++) {
                var candidate = forms[index];
                if (candidate.offsetParent === null && getComputedStyle(candidate).display === 'none') continue;
                event.preventDefault();
                focusSearchInput(candidate);
                return;
            }
        };

        document.addEventListener('keydown', openSearchByHotkey);
    };

    /**
     * characterCounter：输入框实时字数统计，超限高亮并派发 xf:char-limit 事件
     */
    XFAdmin.register('charCounter', function (el, cfg) {
        cfg = cfg || {};
        var input = el.querySelector('[data-xf-char-input]');
        var counter = el.querySelector('[data-xf-char-count]');
        if (!input || !counter) return;
        var max = Number(cfg.max) || 0;
        var min = Number(cfg.min) || 0;
        var wasUnder = false;
        var blurred = false;

        function sync(emit) {
            var length = (input.value || '').length;
            var over = max > 0 && length > max;
            // 空值在未失焦前保持中性，避免页面刚打开就出现红色必填报错；
            // 输入了内容但不足 min，或失焦后仍为空，才判定为低于下限。
            var under = min > 0 && length < min && (length > 0 || blurred);
            var invalid = over || under;
            counter.textContent = max > 0
                ? length + ' / ' + max + ' 字'
                : length + ' 字';
            counter.classList.toggle('text-danger', invalid);
            counter.classList.toggle('fw-semibold', invalid);
            counter.classList.toggle('text-muted', !invalid);
            input.classList.toggle('is-invalid', invalid);
            input.setAttribute('aria-invalid', invalid ? 'true' : 'false');
            if (!emit) {
                wasUnder = under;
                return;
            }
            // 超上限每次输入都派发，便于即时提示；低于下限仅在状态切换时派发，避免连续刷屏
            if (over) {
                el.dispatchEvent(new CustomEvent('xf:char-limit', {
                    bubbles: true,
                    detail: { el: el, length: length, max: max, min: min }
                }));
            }
            if (under && !wasUnder) {
                el.dispatchEvent(new CustomEvent('xf:char-min', {
                    bubbles: true,
                    detail: { el: el, length: length, max: max, min: min }
                }));
            }
            wasUnder = under;
        }

        input.addEventListener('input', function () { sync(true); });
        input.addEventListener('blur', function () { blurred = true; sync(true); });
        sync(false);
    });

    /**
     * stickyBar：吸顶工具条状态监听（rAF 节流），吸附时追加 is-stuck 并派发 xf:sticky-change
     */
    XFAdmin.register('stickyBar', function (el) {
        var sentinel = el.querySelector('.xf-sticky-sentinel');
        if (!sentinel || !global.requestAnimationFrame) return;
        var ticking = false;
        var stuck = false;

        function update() {
            ticking = false;
            var next = sentinel.getBoundingClientRect().top <= el.getBoundingClientRect().top;
            if (next === stuck) return;
            stuck = next;
            el.classList.toggle('is-stuck', stuck);
            el.dispatchEvent(new CustomEvent('xf:sticky-change', {
                bubbles: true,
                detail: { el: el, stuck: stuck }
            }));
        }

        function onScroll() {
            if (ticking) return;
            ticking = true;
            global.requestAnimationFrame(update);
        }

        global.addEventListener('scroll', onScroll, { passive: true });
        update();
        return {
            destroy: function () { global.removeEventListener('scroll', onScroll); }
        };
    });

    /**
     * themeSwitch：明暗主题切换，localStorage 记忆并同步同页所有切换按钮
     */
    XFAdmin.register('themeSwitch', function (el, cfg) {
        cfg = cfg || {};
        var key = cfg.storage_key || 'xf-theme';
        var current = '';

        function apply(theme, persist, emit) {
            current = theme === 'dark' ? 'dark' : 'light';
            document.documentElement.setAttribute('data-bs-theme', current);
            if (persist) {
                try { global.localStorage.setItem(key, current); } catch (e) { /* noop */ }
            }
            var icon = el.querySelector('[data-xf-theme-icon]');
            if (icon) {
                icon.className = 'ti ' + (current === 'dark' ? 'ti-sun' : 'ti-moon') + (icon.className.indexOf('me-1') >= 0 ? ' me-1' : '');
            }
            el.setAttribute('aria-pressed', current === 'dark' ? 'true' : 'false');
            // 仅用户主动切换时广播，避免后初始化实例的 default 反向覆盖先初始化实例
            if (emit) {
                document.dispatchEvent(new CustomEvent('xf:theme-change', {
                    bubbles: true,
                    detail: { theme: current }
                }));
            }
        }

        // 同页多实例同步：任一按钮切换后，其余按钮跟随图标状态
        function onThemeChange(event) {
            if (event.detail && event.detail.theme && event.detail.theme !== current) {
                apply(event.detail.theme, false);
            }
        }
        document.addEventListener('xf:theme-change', onThemeChange);

        var saved = '';
        try { saved = global.localStorage.getItem(key) || ''; } catch (e) { /* noop */ }
        var prefersDark = global.matchMedia && global.matchMedia('(prefers-color-scheme: dark)').matches;
        var initial = saved === 'dark' || saved === 'light'
            ? saved
            : (cfg.default === 'auto' ? (prefersDark ? 'dark' : 'light') : cfg.default);
        apply(initial, false);

        function onClick() {
            apply(current === 'dark' ? 'light' : 'dark', true, true);
        }
        el.addEventListener('click', onClick);
        return {
            destroy: function () {
                el.removeEventListener('click', onClick);
                document.removeEventListener('xf:theme-change', onThemeChange);
            }
        };
    });

    /**
     * copyButton：一键复制（优先 navigator.clipboard，非安全上下文降级 textarea）
     */
    XFAdmin.register('copyButton', function (el, cfg) {
        cfg = cfg || {};
        var label = el.querySelector('[data-xf-copy-label]');
        var icon = el.querySelector('i');
        var originalText = cfg.text || (label ? label.textContent : '复制');
        var timer = null;

        function getText() {
            if (cfg.value) return cfg.value;
            if (cfg.target) {
                var target = safeQuery(cfg.target, document);
                if (target) return target.value !== undefined ? target.value : target.textContent.trim();
            }

            return '';
        }

        function fallbackCopy(text) {
            var temp = document.createElement('textarea');
            temp.value = text;
            temp.style.position = 'fixed';
            temp.style.opacity = '0';
            document.body.appendChild(temp);
            temp.select();
            var ok = false;
            try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
            document.body.removeChild(temp);

            return ok;
        }

        function onClick() {
            var text = getText();
            if (text === '') return;
            var done = function () {
                if (label) label.textContent = cfg.copied_text || '已复制';
                if (icon) { icon.classList.remove('ti-copy'); icon.classList.add('ti-check'); }
                clearTimeout(timer);
                timer = setTimeout(function () {
                    if (label) label.textContent = originalText;
                    if (icon) { icon.classList.remove('ti-check'); icon.classList.add('ti-copy'); }
                }, 1600);
            };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text).then(done).catch(function () {
                    if (fallbackCopy(text)) done();
                });
            } else if (fallbackCopy(text)) {
                done();
            }
        }
        el.addEventListener('click', onClick);
        return {
            destroy: function () { clearTimeout(timer); el.removeEventListener('click', onClick); }
        };
    });

    /**
     * sortableList：原生 HTML5 拖拽排序，同步隐藏字段并派发 xf:sorted 事件
     */
    XFAdmin.register('sortableList', function (el, cfg) {
        cfg = cfg || {};
        var list = el.querySelector('.xf-sortable-list');
        if (!list) return;
        var dragging = null;

        function sync() {
            var items = list.querySelectorAll('.xf-sortable-item');
            var ids = [];
            Array.prototype.forEach.call(items, function (item) {
                ids.push(item.getAttribute('data-xf-sort-id') || '');
            });
            var input = el.querySelector('[data-xf-sort-input]');
            if (input) input.value = ids.join(',');
            el.dispatchEvent(new CustomEvent('xf:sorted', {
                bubbles: true,
                detail: { ids: ids, name: cfg.name || '' }
            }));
        }

        list.addEventListener('dragstart', function (event) {
            var item = event.target.closest ? event.target.closest('.xf-sortable-item') : null;
            if (!item) return;
            dragging = item;
            item.classList.add('is-dragging');
            if (event.dataTransfer) {
                event.dataTransfer.effectAllowed = 'move';
                event.dataTransfer.setData('text/plain', item.getAttribute('data-xf-sort-id') || '');
            }
        });
        list.addEventListener('dragover', function (event) {
            if (!dragging) return;
            event.preventDefault();
            var target = event.target.closest ? event.target.closest('.xf-sortable-item') : null;
            if (!target || target === dragging) return;
            var rect = target.getBoundingClientRect();
            list.insertBefore(dragging, event.clientY > rect.top + rect.height / 2 ? target.nextSibling : target);
        });
        list.addEventListener('drop', function (event) { event.preventDefault(); });
        list.addEventListener('dragend', function () {
            if (dragging) dragging.classList.remove('is-dragging');
            dragging = null;
            sync();
        });
        // 键盘无障碍：Alt + ↑ / ↓ 移动当前项，避免只能依赖鼠标拖拽
        list.addEventListener('keydown', function (event) {
            if (!event.altKey || (event.key !== 'ArrowUp' && event.key !== 'ArrowDown')) return;
            var item = event.target.closest ? event.target.closest('.xf-sortable-item') : null;
            if (!item || !list.contains(item)) return;
            event.preventDefault();
            if (event.key === 'ArrowUp' && item.previousElementSibling) {
                list.insertBefore(item, item.previousElementSibling);
            } else if (event.key === 'ArrowDown' && item.nextElementSibling) {
                list.insertBefore(item.nextElementSibling, item);
            } else {
                return;
            }
            item.focus();
            sync();
        });
    });

    /**
     * splitPane：左右分栏拖动调整，双击复位，可选 localStorage 记忆宽度
     */
    XFAdmin.register('splitPane', function (el, cfg) {
        cfg = cfg || {};
        var left = el.querySelector('.xf-split-left');
        var gutter = el.querySelector('.xf-split-gutter');
        if (!left || !gutter) return;
        var defaultRatio = isFinite(Number(cfg.ratio)) ? Number(cfg.ratio) : 30;
        var min = isFinite(Number(cfg.min)) ? Math.max(5, Number(cfg.min)) : 20;
        var ratio = defaultRatio;
        var key = cfg.storage_key || '';
        var dragging = false;

        function apply(percent) {
            var clamped = Math.max(min, Math.min(100 - min, percent));
            left.style.flex = '0 0 ' + clamped + '%';
            ratio = clamped;
            gutter.setAttribute('aria-valuenow', String(Math.round(clamped)));
            if (key) {
                try { global.localStorage.setItem(key, String(clamped)); } catch (e) { /* noop */ }
            }
        }

        if (key) {
            try {
                var saved = Number(global.localStorage.getItem(key));
                if (isFinite(saved) && saved >= min && saved <= 100 - min) apply(saved);
            } catch (e) { /* noop */ }
        }

        function moveTo(clientX) {
            var rect = el.getBoundingClientRect();
            if (rect.width <= 0) return;
            apply(((clientX - rect.left) / rect.width) * 100);
        }
        function startDrag(event) {
            event.preventDefault();
            dragging = true;
            document.body.classList.add('xf-split-dragging');
        }
        function onMouseMove(event) { if (dragging) moveTo(event.clientX); }
        function onTouchMove(event) {
            if (!dragging || !event.touches || !event.touches[0]) return;
            moveTo(event.touches[0].clientX);
        }
        function endDrag() {
            if (!dragging) return;
            dragging = false;
            document.body.classList.remove('xf-split-dragging');
        }
        function onDblClick() { apply(defaultRatio); }
        function onKeyDown(event) {
            if (event.key === 'ArrowLeft') { event.preventDefault(); apply(ratio - 5); }
            else if (event.key === 'ArrowRight') { event.preventDefault(); apply(ratio + 5); }
            else if (event.key === 'Home') { event.preventDefault(); apply(min); }
            else if (event.key === 'End') { event.preventDefault(); apply(100 - min); }
        }

        gutter.setAttribute('aria-valuemin', String(min));
        gutter.setAttribute('aria-valuemax', String(100 - min));
        gutter.setAttribute('aria-valuenow', String(Math.round(ratio)));
        gutter.addEventListener('mousedown', startDrag);
        gutter.addEventListener('touchstart', startDrag, { passive: false });
        document.addEventListener('mousemove', onMouseMove);
        document.addEventListener('touchmove', onTouchMove, { passive: true });
        document.addEventListener('mouseup', endDrag);
        document.addEventListener('touchend', endDrag);
        gutter.addEventListener('dblclick', onDblClick);
        gutter.addEventListener('keydown', onKeyDown);
        return {
            destroy: function () {
                endDrag();
                gutter.removeEventListener('mousedown', startDrag);
                gutter.removeEventListener('touchstart', startDrag);
                document.removeEventListener('mousemove', onMouseMove);
                document.removeEventListener('touchmove', onTouchMove);
                document.removeEventListener('mouseup', endDrag);
                document.removeEventListener('touchend', endDrag);
                gutter.removeEventListener('dblclick', onDblClick);
                gutter.removeEventListener('keydown', onKeyDown);
            }
        };
    });

    /**
     * tabs：实例级页签增强（持久化 / hash 同步 / 键盘导航 / 面板内表格列宽重算）
     *
     * 所有监听都绑定在单个 Tabs 容器上，绝不通过 document 全局查找，
     * 因此同一页面放置任意多个 Tabs（含嵌套）且每个 Tab 内含多个表格时，
     * 页签状态、搜索面板、分页与列宽均各自独立、互不干扰。
     */
    XFAdmin.register('tabs', function (el, cfg) {
        cfg = cfg || {};
        var links = Array.prototype.slice.call(el.querySelectorAll('[data-bs-toggle="tab"], [data-bs-toggle="pill"]'));
        if (links.length === 0) return;

        var storageKey = typeof cfg.persist === 'string' && cfg.persist !== ''
            ? cfg.persist
            : (cfg.persist ? 'xf-tabs-active-' + (cfg.id || el.id || '') : '');

        function paneOf(link) {
            var sel = link.getAttribute('data-bs-target') || link.getAttribute('href') || '';
            if (sel.charAt(0) !== '#') return null;

            return el.querySelector(sel) || document.getElementById(sel.slice(1));
        }

        // 只重算「本页签面板内」的表格列宽：隐藏 Tab 中初始化的 DataTables 首次宽度为 0，
        // 切换到该 Tab 后需要 adjust() 才能正确展示列布局
        function adjustPane(pane) {
            if (!pane || !global.DataTable) return;
            requestAnimationFrame(function () {
                requestAnimationFrame(function () {
                    var tables = pane.querySelectorAll('table.dataTable');
                    Array.prototype.forEach.call(tables, function (table) {
                        var api = null;
                        try {
                            if (global.jQuery && global.jQuery.fn.dataTable && global.jQuery.fn.dataTable.isDataTable(table)) {
                                api = global.jQuery(table).DataTable();
                            } else if (global.DataTable.Api) {
                                api = new global.DataTable.Api(table);
                            }
                            if (api) api.columns.adjust();
                        } catch (e) { /* 单个表格重算失败不影响其他表格 */ }
                    });
                });
            });
        }

        function activate(link) {
            if (!link || link.classList.contains('disabled')) return;
            if (global.bootstrap && global.bootstrap.Tab) {
                global.bootstrap.Tab.getOrCreateInstance(link).show();

                return;
            }
            // Bootstrap 缺失时降级为纯 class 切换，保证基础页签可用
            links.forEach(function (item) {
                item.classList.remove('active');
                item.setAttribute('aria-selected', 'false');
                item.setAttribute('tabindex', '-1');
            });
            link.classList.add('active');
            link.setAttribute('aria-selected', 'true');
            link.setAttribute('tabindex', '0');
            el.querySelectorAll('.tab-pane').forEach(function (pane) {
                pane.classList.remove('show', 'active');
            });
            var pane = paneOf(link);
            if (pane) pane.classList.add('show', 'active');
        }

        // 恢复上次激活页签：URL hash 优先（分享链接），其次本地存储
        var initialLink = null;
        if (cfg.hash && global.location.hash) {
            var hash = global.location.hash.slice(1);
            initialLink = links.filter(function (link) {
                var pane = paneOf(link);

                return pane && pane.id === hash;
            })[0] || null;
        }
        if (!initialLink && storageKey) {
            try {
                var saved = global.localStorage.getItem(storageKey);
                if (saved) {
                    initialLink = links.filter(function (link) {
                        var pane = paneOf(link);

                        return pane && pane.id === saved;
                    })[0] || null;
                }
            } catch (e) { /* localStorage 被禁用时静默跳过 */ }
        }
        // 切换事件只监听本容器：写存储、同步 hash、重算本面板内表格
        // 先绑定再恢复激活，确保恢复动作触发的 shown.bs.tab 也不会漏记
        el.addEventListener('shown.bs.tab', function (event) {
            var link = event.target;
            if (!link || !link.matches('[data-bs-toggle="tab"], [data-bs-toggle="pill"]')) return;
            var pane = paneOf(link);
            if (storageKey && pane) {
                try { global.localStorage.setItem(storageKey, pane.id); } catch (e) { /* noop */ }
            }
            if (cfg.hash && pane && global.history && global.history.replaceState) {
                try { global.history.replaceState(null, '', '#' + pane.id); } catch (e) { /* noop */ }
            }
            adjustPane(pane);
        });

        if (initialLink) activate(initialLink);

        // 键盘导航：← / → / Home / End 仅作用于本容器的页签
        if (cfg.keyboard) {
            el.addEventListener('keydown', function (event) {
                var link = event.target && event.target.closest
                    ? event.target.closest('[data-bs-toggle="tab"], [data-bs-toggle="pill"]')
                    : null;
                if (!link || links.indexOf(link) === -1) return;
                var enabled = links.filter(function (item) { return !item.classList.contains('disabled'); });
                var index = enabled.indexOf(link);
                if (index === -1) return;
                var next = null;
                if (event.key === 'ArrowRight') next = enabled[(index + 1) % enabled.length];
                else if (event.key === 'ArrowLeft') next = enabled[(index - 1 + enabled.length) % enabled.length];
                else if (event.key === 'Home') next = enabled[0];
                else if (event.key === 'End') next = enabled[enabled.length - 1];
                if (next) {
                    event.preventDefault();
                    activate(next);
                    next.focus();
                }
            });
        }

        // 首次进入时重算当前激活面板内的表格列宽
        var activeLink = links.filter(function (link) { return link.classList.contains('active'); })[0];
        if (activeLink) adjustPane(paneOf(activeLink));
    });

    /**
     * confirmButton：二次确认按钮（限时内再点一次才执行，无弹窗）
     * 确认后派发 xf:confirm；若配置了 url 则跳转，否则交由业务事件接管。
     */
    XFAdmin.register('confirmButton', function (el, cfg) {
        cfg = cfg || {};
        var label = el.querySelector('[data-xf-confirm-label]');
        var icon = el.querySelector('i');
        var originalText = label ? label.textContent : (cfg.text || '确认');
        var originalIcon = icon ? icon.className : '';
        var armed = false;
        var timer = null;

        function disarm() {
            armed = false;
            if (timer) { clearTimeout(timer); timer = null; }
            if (label) label.textContent = originalText;
            if (icon) icon.className = originalIcon;
        }

        el.addEventListener('click', function (event) {
            if (!armed) {
                armed = true;
                if (label) label.textContent = cfg.confirm_text || '再点一次确认';
                if (icon) icon.className = 'ti ti-alert-triangle me-1';
                var timeout = Number(cfg.timeout);
                if (!isFinite(timeout) || timeout <= 0) timeout = 3000;
                timer = setTimeout(disarm, timeout);
                return;
            }
            clearTimeout(timer);
            armed = false;
            var detail = { url: cfg.url || '' };
            el.dispatchEvent(new CustomEvent('xf:confirm', { bubbles: true, detail: detail }));
            if (detail.url) {
                // 跳转地址必须经过同源白名单，避免配置注入导致外部钓鱼跳转
                var target = safeRedirect(detail.url);
                if (target) {
                    event.preventDefault();
                    global.location.href = target;
                }
            }
        });
    });

    /**
     * inlineEditable：行内可编辑文本（Enter 保存，Esc 取消，失焦保存）
     * 保存后更新显示文本与隐藏字段，并派发 xf:inline-save。
     */
    XFAdmin.register('inlineEditable', function (el) {
        var valueEl = el.querySelector('[data-xf-inline-value]');
        var input = el.querySelector('[data-xf-inline-input]');
        var hidden = el.querySelector('[data-xf-inline-hidden]');
        var trigger = el.querySelector('[data-xf-inline-trigger]');
        if (!valueEl || !input) return;

        var oldValue = input.value;

        function open() {
            input.value = oldValue;
            valueEl.classList.add('d-none');
            input.classList.remove('d-none');
            input.focus();
            input.select();
        }

        function close() {
            input.classList.add('d-none');
            valueEl.classList.remove('d-none');
        }

        function save() {
            var next = input.value.trim();
            var changed = next !== oldValue;
            oldValue = next;
            valueEl.textContent = next !== '' ? next : (input.placeholder || '点击编辑…');
            valueEl.classList.toggle('text-muted', next === '');
            if (hidden) hidden.value = next;
            close();
            if (changed) {
                el.dispatchEvent(new CustomEvent('xf:inline-save', {
                    bubbles: true,
                    detail: { name: hidden ? hidden.name : '', value: next }
                }));
            }
        }

        function cancel() {
            input.value = oldValue;
            close();
        }

        valueEl.addEventListener('click', open);
        if (trigger) trigger.addEventListener('click', open);
        input.addEventListener('keydown', function (event) {
            if (event.key === 'Enter') { event.preventDefault(); save(); }
            else if (event.key === 'Escape') { event.preventDefault(); cancel(); }
        });
        input.addEventListener('blur', function () {
            if (!input.classList.contains('d-none')) save();
        });
    });

    /**
     * filterChipBar：已选筛选条件标签栏（逐项移除 / 一键清空）
     * 移除派发 xf:filter-remove，清空派发 xf:filter-clear。
     */
    XFAdmin.register('filterChipBar', function (el) {
        el.addEventListener('click', function (event) {
            var close = event.target.closest('[data-xf-filter-clear]');
            if (close && el.contains(close)) {
                var chips = Array.prototype.slice.call(el.querySelectorAll('.xf-filter-chip'));
                chips.forEach(function (chip) { chip.remove(); });
                el.dispatchEvent(new CustomEvent('xf:filter-clear', { bubbles: true, detail: {} }));
                return;
            }
            var remove = event.target.closest('.xf-filter-chip-close');
            if (!remove || !el.contains(remove)) return;
            var chip = remove.closest('.xf-filter-chip');
            if (!chip) return;
            var detail = {
                key: chip.getAttribute('data-key') || '',
                value: chip.getAttribute('data-value') || '',
                label: chip.getAttribute('data-label') || ''
            };
            chip.remove();
            el.dispatchEvent(new CustomEvent('xf:filter-remove', { bubbles: true, detail: detail }));
        });
    });

    /**
     * scrollToTop：返回顶部按钮（超过阈值显示，点击平滑滚动）
     * 同时兼容 window 滚动与 SimpleBar 等内部滚动容器（INSPINIA 布局使用后者）。
     */
    XFAdmin.register('scrollToTop', function (el, cfg) {
        cfg = cfg || {};
        var offset = Number(cfg.offset);
        if (!isFinite(offset) || offset < 0) offset = 240;

        // 取内容区滚动容器：优先 .content-page 内，其次页面中最大的 simplebar 容器
        // SimpleBar 可能晚于组件初始化，因此按需要惰性查找并只绑定一次
        var container = null;

        function findContainer() {
            if (container && container.isConnected) return container;
            var content = document.querySelector('.content-page');
            var wrappers = Array.prototype.slice.call(document.querySelectorAll('.simplebar-content-wrapper'));
            container = (content && content.querySelector('.simplebar-content-wrapper'))
                || wrappers.sort(function (a, b) { return b.scrollHeight - a.scrollHeight; })[0]
                || null;
            if (container && !container.__xfScrollTopBound) {
                container.__xfScrollTopBound = true;
                container.addEventListener('scroll', sync, { passive: true });
            }
            return container;
        }

        function scrollTop() {
            var c = findContainer();
            return c ? c.scrollTop : (global.pageYOffset || document.documentElement.scrollTop || 0);
        }

        function sync() {
            // 每次同步都重新确认当前滚动容器（SimpleBar 可能晚于组件初始化）
            findContainer();
            el.classList.toggle('is-visible', scrollTop() > offset);
        }

        global.addEventListener('scroll', sync, { passive: true });
        sync();

        function onClick() {
            var target = findContainer() || global;
            if (typeof target.scrollTo === 'function') {
                target.scrollTo({ top: 0, behavior: 'smooth' });
            } else {
                target.scrollTop = 0;
            }
            el.dispatchEvent(new CustomEvent('xf:scroll-top', { bubbles: true, detail: {} }));
        }
        el.addEventListener('click', onClick);
        return {
            destroy: function () {
                el.removeEventListener('click', onClick);
                global.removeEventListener('scroll', sync);
                if (container && container.__xfScrollTopBound) {
                    container.removeEventListener('scroll', sync);
                    container.__xfScrollTopBound = false;
                }
            }
        };
    });

    /**
     * scrollProgress：页面或指定容器的滚动进度条（原生 JS）
     * 进度变化时派发 xf:progress-change（detail: {percent, raw, reverse}）。
     */
    XFAdmin.register('scrollProgress', function (el, cfg) {
        cfg = cfg || {};
        var bar = el.querySelector('[data-xf-progress-bar]');
        if (!bar) return;
        var reverse = !!cfg.reverse;
        var ticking = false;
        var lastPercent = -1;
        var boundContainer = null;

        function onScroll() {
            if (ticking) return;
            ticking = true;
            if (global.requestAnimationFrame) global.requestAnimationFrame(update);
            else update();
        }

        // 未指定 container 时，自动兼容 window 与 SimpleBar 等内部滚动容器
        // （INSPINIA 后台布局的内容区在 .simplebar-content-wrapper 内滚动）
        function findContainer() {
            var c = cfg.container
                ? safeQuery(cfg.container, document)
                : (function () {
                    var content = document.querySelector('.content-page');
                    var wrappers = Array.prototype.slice.call(document.querySelectorAll('.simplebar-content-wrapper'));
                    var found = (content && content.querySelector('.simplebar-content-wrapper'))
                        || wrappers.sort(function (a, b) { return b.scrollHeight - a.scrollHeight; })[0]
                        || null;
                    return found && found.scrollHeight > found.clientHeight ? found : null;
                })();
            if (c !== boundContainer) {
                if (boundContainer) boundContainer.removeEventListener('scroll', onScroll);
                if (c) c.addEventListener('scroll', onScroll, { passive: true });
                boundContainer = c;
            }
            return c;
        }

        function update() {
            ticking = false;
            var c = findContainer();
            var top, max;
            if (c) {
                top = c.scrollTop || 0;
                max = Math.max(0, (c.scrollHeight || 0) - (c.clientHeight || 0));
            } else {
                top = global.pageYOffset || document.documentElement.scrollTop || 0;
                max = Math.max(0, (document.documentElement.scrollHeight || 0) - (global.innerHeight || 0));
            }
            var percent = max > 0 ? Math.max(0, Math.min(100, (top / max) * 100)) : 0;
            var shown = reverse ? 100 - percent : percent;
            var rounded = Math.round(shown);
            bar.style.width = shown.toFixed(2) + '%';
            el.setAttribute('aria-valuenow', String(rounded));
            if (rounded !== lastPercent) {
                lastPercent = rounded;
                el.dispatchEvent(new CustomEvent('xf:progress-change', {
                    bubbles: true,
                    detail: { percent: rounded, raw: shown, reverse: reverse }
                }));
            }
        }

        global.addEventListener('scroll', onScroll, { passive: true });
        update();
        return {
            destroy: function () {
                global.removeEventListener('scroll', onScroll);
                if (boundContainer) boundContainer.removeEventListener('scroll', onScroll);
            }
        };
    });

    /**
     * qrCode：用包内 qrcode-generator 生成 SVG 二维码，支持下载与就绪事件
     */
    XFAdmin.register('qrCode', function (el, cfg) {
        cfg = cfg || {};
        var body = el.querySelector('[data-xf-qr-body]');
        if (!body) return;
        if (typeof qrcode !== 'function') {
            body.innerHTML = '<span class="text-danger small">二维码库未加载</span>';
            return;
        }
        var value = String(cfg.value == null ? '' : cfg.value);
        if (value === '') {
            body.innerHTML = '<span class="text-muted small">暂无二维码内容</span>';
            return;
        }
        var ec = ['L', 'M', 'Q', 'H'].indexOf(cfg.ec) >= 0 ? cfg.ec : 'M';
        var fg = /^#[0-9a-fA-F]{3,8}$/.test(String(cfg.fg || '')) ? cfg.fg : '#111827';
        var bg = /^#[0-9a-fA-F]{3,8}$/.test(String(cfg.bg || '')) ? cfg.bg : '#ffffff';
        var size = Math.max(80, Math.min(480, Number(cfg.size) || 160));

        try {
            var qr = qrcode(0, ec);
            qr.addData(value, 'Byte');
            qr.make();
            var svg = qr.createSvgTag({ cellSize: 4, margin: 4, scalable: true })
                .replace(/fill="white"/g, 'fill="' + bg + '"')
                .replace(/fill="black"/g, 'fill="' + fg + '"');
            var dataUrl = qr.createDataURL(4, 16);
            body.innerHTML = '<div class="xf-qr-svg" style="width:' + size + 'px;height:' + size + 'px;">' + svg + '</div>';

            var btn = el.querySelector('[data-xf-qr-download]');
            function onDownload() {
                var a = document.createElement('a');
                a.href = dataUrl;
                a.download = 'qrcode.gif';
                document.body.appendChild(a);
                a.click();
                document.body.removeChild(a);
            }
            if (btn) btn.addEventListener('click', onDownload);
            el.dispatchEvent(new CustomEvent('xf:qr-ready', {
                bubbles: true,
                detail: { value: value, dataUrl: dataUrl }
            }));
            return {
                destroy: function () { if (btn) btn.removeEventListener('click', onDownload); }
            };
        } catch (e) {
            body.innerHTML = '<span class="text-danger small">二维码生成失败：内容过长或含非法字符</span>';
        }
    });

    /**
     * signaturePad：手写签名板（Pointer Events，支持鼠标 / 触屏 / 触控笔）
     * 笔迹自动写入隐藏字段，撤销 / 清空时派发 xf:signature-change。
     */
    XFAdmin.register('signaturePad', function (el, cfg) {
        cfg = cfg || {};
        var canvas = el.querySelector('[data-xf-signature-canvas]');
        var hidden = el.querySelector('[data-xf-signature-input]');
        var undoBtn = el.querySelector('[data-xf-signature-undo]');
        var clearBtn = el.querySelector('[data-xf-signature-clear]');
        if (!canvas || !canvas.getContext) return;
        var ctx = canvas.getContext('2d');
        if (!ctx) return;

        var logicalW = Math.max(160, Number(cfg.width) || canvas.width || 480);
        var logicalH = Math.max(80, Number(cfg.height) || canvas.height || 180);
        var dpr = global.devicePixelRatio || 1;
        canvas.width = Math.round(logicalW * dpr);
        canvas.height = Math.round(logicalH * dpr);
        ctx.scale(dpr, dpr);

        var color = /^#[0-9a-fA-F]{3,8}$/.test(String(cfg.color || '')) ? cfg.color : '#1e293b';
        var lineWidth = Math.max(1, Number(cfg.lineWidth) || 2);
        var strokes = [];
        var current = null;
        var drawing = false;
        var initialImg = null;

        function redraw() {
            ctx.clearRect(0, 0, logicalW, logicalH);
            if (initialImg) ctx.drawImage(initialImg, 0, 0, logicalW, logicalH);
            ctx.strokeStyle = color;
            ctx.lineWidth = lineWidth;
            ctx.lineCap = 'round';
            ctx.lineJoin = 'round';
            strokes.forEach(function (stroke) {
                if (stroke.length < 2) return;
                ctx.beginPath();
                ctx.moveTo(stroke[0].x, stroke[0].y);
                for (var i = 1; i < stroke.length; i++) ctx.lineTo(stroke[i].x, stroke[i].y);
                ctx.stroke();
            });
        }

        function emit() {
            var empty = strokes.length === 0 && !initialImg;
            var dataUrl = empty ? '' : canvas.toDataURL('image/png');
            if (hidden) hidden.value = dataUrl;
            el.dispatchEvent(new CustomEvent('xf:signature-change', {
                bubbles: true,
                detail: { name: cfg.name || '', empty: empty, dataUrl: dataUrl }
            }));
        }

        function pointOf(event) {
            var rect = canvas.getBoundingClientRect();
            return {
                x: (event.clientX - rect.left) * (logicalW / (rect.width || logicalW)),
                y: (event.clientY - rect.top) * (logicalH / (rect.height || logicalH))
            };
        }

        function onDown(event) {
            if (event.button !== undefined && event.button !== 0) return;
            event.preventDefault();
            // 落笔即视为重新签名，替换编辑回填的旧签名
            initialImg = null;
            drawing = true;
            current = [pointOf(event)];
            strokes.push(current);
            if (canvas.setPointerCapture && event.pointerId !== undefined) {
                try { canvas.setPointerCapture(event.pointerId); } catch (e) { /* noop */ }
            }
        }

        function onMove(event) {
            if (!drawing || !current) return;
            event.preventDefault();
            current.push(pointOf(event));
            redraw();
        }

        function onUp() {
            if (!drawing) return;
            drawing = false;
            current = null;
            emit();
        }

        function onClear() {
            strokes = [];
            current = null;
            initialImg = null;
            redraw();
            emit();
        }

        function onUndo() {
            if (initialImg) {
                initialImg = null;
            } else {
                strokes.pop();
            }
            current = null;
            redraw();
            emit();
        }

        canvas.addEventListener('pointerdown', onDown);
        canvas.addEventListener('pointermove', onMove);
        canvas.addEventListener('pointerup', onUp);
        canvas.addEventListener('pointercancel', onUp);
        if (undoBtn) undoBtn.addEventListener('click', onUndo);
        if (clearBtn) clearBtn.addEventListener('click', onClear);

        // 编辑已有签名时按初始 dataURL 回填画布
        if (cfg.value && /^data:image\//.test(String(cfg.value))) {
            var img = new Image();
            img.onload = function () {
                initialImg = img;
                redraw();
            };
            img.src = cfg.value;
        } else {
            redraw();
        }

        return {
            destroy: function () {
                canvas.removeEventListener('pointerdown', onDown);
                canvas.removeEventListener('pointermove', onMove);
                canvas.removeEventListener('pointerup', onUp);
                canvas.removeEventListener('pointercancel', onUp);
                if (undoBtn) undoBtn.removeEventListener('click', onUndo);
                if (clearBtn) clearBtn.removeEventListener('click', onClear);
            }
        };
    });

    /*
     * otpInput：验证码 / 一次性密码输入（自动跳格、退格回退、粘贴填充、隐藏域同步）
     */
    XFAdmin.register('otpInput', function (el, cfg) {
        cfg = cfg || {};
        var cells = Array.prototype.slice.call(el.querySelectorAll('[data-xf-otp-index]'));
        var hidden = el.querySelector('[data-xf-otp-hidden]');
        if (!cells.length) return;
        var numeric = !!cfg.numeric;
        var length = cells.length;
        var handlers = [];

        function clean(v) {
            return numeric ? String(v == null ? '' : v).replace(/\D/g, '') : String(v == null ? '' : v).replace(/\s/g, '');
        }
        function focusCell(i) {
            if (!cells[i]) return;
            cells[i].focus();
            if (cells[i].select) cells[i].select();
        }
        function sync(emit) {
            var value = cells.map(function (c) { return c.value || ''; }).join('');
            if (hidden) hidden.value = value;
            if (!emit) return;
            el.dispatchEvent(new CustomEvent('xf:otp-change', {
                bubbles: true,
                detail: { value: value, complete: value.length === length, el: el }
            }));
            if (value.length === length) {
                el.dispatchEvent(new CustomEvent('xf:otp-complete', {
                    bubbles: true,
                    detail: { value: value, el: el }
                }));
            }
        }
        function fillFrom(start, raw) {
            var v = clean(raw);
            for (var k = 0; k < v.length && start + k < length; k++) {
                cells[start + k].value = v.charAt(k);
            }
            focusCell(Math.min(length - 1, start + v.length));
            sync(true);
        }

        cells.forEach(function (cell, idx) {
            function onInput() {
                var v = clean(cell.value);
                if (v.length > 1) { fillFrom(idx, v); return; }
                cell.value = v.slice(-1);
                sync(true);
                if (cell.value && idx < length - 1) focusCell(idx + 1);
            }
            function onKeydown(e) {
                if (e.key === 'Backspace') {
                    if (!cell.value && idx > 0) {
                        e.preventDefault();
                        cells[idx - 1].value = '';
                        focusCell(idx - 1);
                        sync(true);
                    }
                } else if (e.key === 'ArrowLeft' && idx > 0) {
                    e.preventDefault();
                    focusCell(idx - 1);
                } else if (e.key === 'ArrowRight' && idx < length - 1) {
                    e.preventDefault();
                    focusCell(idx + 1);
                } else if (numeric && e.key.length === 1 && !/\d/.test(e.key)
                    && !e.ctrlKey && !e.metaKey && !e.altKey) {
                    e.preventDefault();
                }
            }
            function onPaste(e) {
                var clip = e.clipboardData || global.clipboardData;
                var text = clip ? clip.getData('text') : '';
                var v = clean(text);
                if (!v) return;
                e.preventDefault();
                fillFrom(idx, v);
            }
            cell.addEventListener('input', onInput);
            cell.addEventListener('keydown', onKeydown);
            cell.addEventListener('paste', onPaste);
            handlers.push([cell, 'input', onInput], [cell, 'keydown', onKeydown], [cell, 'paste', onPaste]);
        });
        sync(false);
        return {
            destroy: function () {
                handlers.forEach(function (h) { h[0].removeEventListener(h[1], h[2]); });
            }
        };
    });

    /*
     * ratingInput：可交互星级评分（点击/半星/键盘方向键/隐藏域同步）
     */
    XFAdmin.register('ratingInput', function (el, cfg) {
        cfg = cfg || {};
        var stars = Array.prototype.slice.call(el.querySelectorAll('[data-xf-rating-value]'));
        var hidden = el.querySelector('[data-xf-rating-hidden]');
        var label = el.querySelector('.xf-rating-value');
        if (!stars.length) return;
        var max = stars.length;
        var allowHalf = !!cfg.allowHalf;
        var readonly = !!cfg.readonly || el.classList.contains('is-readonly');
        var current = Number(cfg.value) || 0;

        function render(v) {
            current = Math.max(0, Math.min(max, v));
            stars.forEach(function (btn) {
                var n = Number(btn.getAttribute('data-xf-rating-value'));
                var state = current >= n ? 'full'
                    : (allowHalf && current >= n - 0.5 && current < n ? 'half' : 'empty');
                btn.setAttribute('data-xf-rating-state', state);
                btn.setAttribute('aria-checked', state === 'empty' ? 'false' : 'true');
                var icon = btn.querySelector('i');
                if (icon) {
                    icon.className = 'ti ' + (state === 'full' ? 'ti-star-filled'
                        : (state === 'half' ? 'ti-star-half-filled' : 'ti-star'));
                }
            });
            var shown = Math.round(current * 10) / 10;
            var text = String(shown);
            if (label) label.textContent = text + ' / ' + max;
            if (hidden) hidden.value = text;
            return text;
        }
        function commit(v) {
            var text = render(v);
            el.dispatchEvent(new CustomEvent('xf:rating-change', {
                bubbles: true,
                detail: { value: Number(text), name: cfg.name || '', el: el }
            }));
        }
        function focusFor(v) {
            var idx = Math.max(0, Math.min(max - 1, Math.ceil(v) - 1));
            if (stars[idx]) stars[idx].focus();
        }
        function onClick(e) {
            if (readonly) return;
            var btn = e.currentTarget;
            var n = Number(btn.getAttribute('data-xf-rating-value'));
            if (allowHalf) {
                var rect = btn.getBoundingClientRect();
                if (rect.width > 0 && (e.clientX - rect.left) < rect.width / 2) n -= 0.5;
            }
            commit(n);
        }
        function onKeydown(e) {
            if (readonly) return;
            var step = allowHalf ? 0.5 : 1;
            var next = null;
            if (e.key === 'ArrowRight' || e.key === 'ArrowUp') next = current + step;
            else if (e.key === 'ArrowLeft' || e.key === 'ArrowDown') next = current - step;
            else if (e.key === 'Home') next = 0;
            else if (e.key === 'End') next = max;
            else if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                commit(Number(e.currentTarget.getAttribute('data-xf-rating-value')));
                return;
            }
            if (next !== null) {
                e.preventDefault();
                commit(next);
                focusFor(next);
            }
        }
        stars.forEach(function (btn) {
            btn.addEventListener('click', onClick);
            btn.addEventListener('keydown', onKeydown);
        });
        render(current);
        return {
            destroy: function () {
                stars.forEach(function (btn) {
                    btn.removeEventListener('click', onClick);
                    btn.removeEventListener('keydown', onKeydown);
                });
            }
        };
    });

    /*
     * expandableText：长文本按行数折叠，溢出时才显示展开/收起按钮
     */
    XFAdmin.register('expandableText', function (el, cfg) {
        cfg = cfg || {};
        var body = el.querySelector('.xf-expandable-body');
        var btn = el.querySelector('.xf-expandable-toggle');
        var label = el.querySelector('.xf-expandable-label');
        var icon = el.querySelector('.xf-expandable-icon');
        if (!body || !btn) return;
        var more = cfg.more || '展开';
        var less = cfg.less || '收起';
        var lines = Math.max(1, Number(cfg.lines) || 3);
        var expanded = !!cfg.expanded;
        var ro = null;

        function check() {
            if (expanded) { btn.classList.remove('d-none'); return; }
            btn.classList.toggle('d-none', body.scrollHeight - body.clientHeight <= 2);
        }
        function onClick() {
            expanded = !expanded;
            el.classList.toggle('is-expanded', expanded);
            body.style.webkitLineClamp = expanded ? '' : String(lines);
            btn.setAttribute('aria-expanded', expanded ? 'true' : 'false');
            if (label) label.textContent = expanded ? less : more;
            if (icon) icon.className = 'ti ' + (expanded ? 'ti-chevron-up' : 'ti-chevron-down') + ' xf-expandable-icon';
            check();
            el.dispatchEvent(new CustomEvent('xf:expandable-toggle', {
                bubbles: true,
                detail: { expanded: expanded, el: el }
            }));
        }
        btn.addEventListener('click', onClick);
        if (global.ResizeObserver) {
            ro = new global.ResizeObserver(check);
            ro.observe(body);
        }
        check();
        return {
            destroy: function () {
                btn.removeEventListener('click', onClick);
                if (ro) ro.disconnect();
            }
        };
    });

    global.XFAdmin = XFAdmin;
})(window);
