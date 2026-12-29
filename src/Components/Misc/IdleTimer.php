<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\Misc;

use zxf\XfAdmin\Components\Component;
use zxf\XfAdmin\XfAdmin;

/**
 * 空闲计时器（misc-idle-timer）—— 用户无操作超时后派发事件或同源跳转
 *
 * XfAdmin::idleTimer([
 *     'timeout'   => 60,           // 秒
 *     'onIdleUrl' => '/lock',      // 触发时跳转（仅允许同源地址）
 *     'warn'      => 10,           // 提前多少秒提醒（0 = 不提醒）
 *     'warnText'  => '即将因闲置而锁定',
 * ])
 *
 * 安全说明：不再支持 onIdle 任意字符串代码（原 new Function 存在客户端代码注入风险）。
 * 业务回调请监听 'xf.idle' / 'xf.idle.warn'（同时别名派发 'xf:idle' / 'xf:idle.warn'），
 * 或传入已存在的全局函数名（如 'App.onIdle'）。
 */
class IdleTimer extends Component
{
    /**
     * defaults（protected实例方法）
     *
     * @return array result
     */
    protected function defaults(): array
    {
        return [
            'timeout' => 60,
            'warn' => 0,
            'warnText' => '您已闲置，即将自动锁定',
            'onIdleUrl' => '',
            'onIdle' => '',          // 兼容保留：仅接受全局函数名，绝不执行任意字符串代码
        ];
    }

    /**
     * assets（protected实例方法）
     *
     * @return array result
     */
    protected function assets(): array
    {
        return [];
    }

    /**
     * html（protected实例方法）
     *
     * @return string result
     */
    protected function html(): string
    {
        $id = $this->resolveId('idle');
        $config = [
            'timeout' => $this->intOpt('timeout'),
            'warn' => $this->intOpt('warn'),
            'warnText' => $this->stringOpt('warnText'),
            // 同源校验：拦截 javascript: 等伪协议与外链，防钓鱼跳转
            'onIdleUrl' => $this->safeUrl($this->get('onIdleUrl')),
            // 仅允许白名单形式的全局函数名（字母/数字/下划线/点），绝不使用 new Function
            'onIdle' => preg_match('/^[a-zA-Z_$][a-zA-Z0-9_$.]*$/', $this->stringOpt('onIdle')) === 1
                ? $this->stringOpt('onIdle')
                : '',
        ];

        $html = '<span'.$this->attrs([
            'id' => $id,
            'style' => 'display:none',
            'data-xf' => 'idle-timer',
            'data-xf-config' => $this->escape(json_encode($config, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?: '{}'),
        ]).'></span>';

        $js = <<<'JS'
XFAdmin.register("idle-timer", function (el, cfg) {
    cfg = cfg || {};
    var t = Math.max(1, Number(cfg.timeout) || 60) * 1000;
    var warnMs = Math.max(0, Number(cfg.warn) || 0) * 1000;
    var warnText = cfg.warnText || "您已闲置，即将自动锁定";
    var onIdleUrl = cfg.onIdleUrl || "";
    var onIdleName = cfg.onIdle || "";
    var timer = null, warnTimer = null, idle = false;

    function emit(name, detail) {
        // 同时派发旧版点号事件与新版冒号事件，保证已有监听兼容
        el.dispatchEvent(new CustomEvent(name, { bubbles: true, detail: detail }));
        el.dispatchEvent(new CustomEvent(name.replace(".", ":"), { bubbles: true, detail: detail }));
    }

    function reset() {
        clearTimeout(timer);
        clearTimeout(warnTimer);
        idle = false;
        timer = setTimeout(fire, t);
        if (warnMs > 0 && warnMs < t) {
            warnTimer = setTimeout(function () {
                if (idle) return;
                emit("xf.idle.warn", { el: el, timeout: t / 1000, warnText: warnText });
                if (window.XFAdmin && XFAdmin.toast) {
                    XFAdmin.toast({
                        title: "闲置提醒",
                        body: warnText,
                        variant: "warning",
                        delay: Math.min(warnMs, 8000)
                    });
                }
            }, t - warnMs);
        }
    }

    function resolveCallback(name) {
        var cur = window;
        var parts = String(name || "").split(".");
        for (var i = 0; i < parts.length; i++) {
            if (!cur || !Object.prototype.hasOwnProperty.call(cur, parts[i])) return null;
            cur = cur[parts[i]];
        }
        return typeof cur === "function" ? cur : null;
    }

    function fire() {
        idle = true;
        clearTimeout(warnTimer);
        var safeUrl = window.XFAdmin && XFAdmin.safeRedirect ? XFAdmin.safeRedirect(onIdleUrl) : "";
        emit("xf.idle", { el: el, timeout: t / 1000, url: safeUrl });
        // 仅支持调用白名单形式的全局函数名，不动态编译字符串代码
        var fn = resolveCallback(onIdleName);
        if (fn) {
            try { fn({ el: el, timeout: t / 1000 }); } catch (e) { console.error("[XfAdmin] 空闲回调执行失败", e); }
        }
        if (safeUrl) {
            window.location.href = safeUrl;
            return;
        }
        if (!fn && window.XFAdmin && XFAdmin.toast) {
            XFAdmin.toast({
                title: "空闲检测",
                body: "检测到您已闲置 " + (t / 1000) + " 秒",
                variant: "info"
            });
        }
        reset();
    }

    var events = ["mousemove", "keydown", "click", "scroll", "touchstart"];
    function onActivity() { reset(); }
    events.forEach(function (ev) { document.addEventListener(ev, onActivity, { passive: true, capture: true }); });
    reset();

    return {
        destroy: function () {
            clearTimeout(timer);
            clearTimeout(warnTimer);
            events.forEach(function (ev) { document.removeEventListener(ev, onActivity, true); });
        }
    };
});
JS;
        XfAdmin::assets()->inlineJs($js, 'xf-idle-timer');

        return $html;
    }
}
