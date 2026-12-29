<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\Misc;

use zxf\XfAdmin\Components\Component;
use zxf\XfAdmin\XfAdmin;

/**
 * 浏览器标签角标通知（misc-live-favicon）—— 在 favicon 上显示未读数量
 *
 * XfAdmin::tinycon(['count' => 5, 'color' => '#e63757'])
 * 运行时可更新：XFAdmin.tinycon.set(12)
 */
class Tinycon extends Component
{
    /**
     * defaults（protected实例方法）
     *
     * @return array result
     */
    protected function defaults(): array
    {
        return ['count' => 0, 'color' => '#e63757', 'background' => '#3e60d5'];
    }

    /**
     * assets（protected实例方法）
     *
     * @return array result
     */
    protected function assets(): array
    {
        return ['tinycon'];
    }

    /**
     * html（protected实例方法）
     *
     * @return string result
     */
    protected function html(): string
    {
        $id = $this->resolveId('tinycon');
        $this->set('id', $id);
        // data-* 必须直接放入 attrs() 数组才会输出到 DOM（此前仅 set() 写入配置，JS 端 getAttribute 取不到）；
        // attrs() 内部会对值做 HTML 转义，data-count 走 (int) 强转，颜色值直接传入即可。
        // data-xf="tinycon" 是前端扫描入口（XFAdmin.scan 只处理 [data-xf] 元素），缺失会导致注册的处理器永不触发。
        // 颜色只接受十六进制值，防止异常字符串进入 Canvas 绘图上下文
        $hex = static fn (mixed $value, string $default): string => is_scalar($value)
            && preg_match('/^#[0-9a-fA-F]{3,8}$/', trim((string) $value)) === 1
                ? trim((string) $value)
                : $default;

        $html = '<span'.$this->attrs([
            'id' => $id,
            'data-xf' => 'tinycon',
            'style' => 'display:none',
            'data-count' => $this->intOpt('count'),
            'data-color' => $hex($this->get('color'), '#e63757'),
            'data-bg' => $hex($this->get('background'), '#3e60d5'),
        ]).'></span>';

        // 包内 tinycon.min.js 的公开 API 为 setOptions({color,background}) 与 setBubble(n)，
        // 并不存在 setBubbleColor / setBubbleBackgroundColor（原实现必抛 TypeError）。
        // 注册带销毁钩子，避免 AJAX 重扫时重复 setOptions/setBubble 及全局句柄泄漏。
        $js = 'XFAdmin.register("tinycon",function(el){if(!window.Tinycon)return;'
            .'var c=parseInt(el.getAttribute("data-count")||"0",10);'
            .'var color=el.getAttribute("data-color"),bg=el.getAttribute("data-bg");'
            .'if((color||bg)&&Tinycon.setOptions){var opts={};if(color)opts.color=color;if(bg)opts.background=bg;Tinycon.setOptions(opts);}'
            .'if(c>0)Tinycon.setBubble(c);'
            .'var api={set:function(n){Tinycon.setBubble(n);},el:el};'
            .'XFAdmin.tinycon=api;'
            .'return {destroy:function(){if(XFAdmin.tinycon===api)XFAdmin.tinycon=null;}};});';
        XfAdmin::assets()->inlineJs($js, 'xf-tinycon');

        return $html;
    }
}
