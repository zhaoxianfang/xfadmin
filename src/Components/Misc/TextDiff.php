<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\Misc;

use zxf\XfAdmin\Components\Component;
use zxf\XfAdmin\XfAdmin;

/**
 * 文本对比（misc-text-diff）—— 基于本地 jsdiff 渲染行内/并排差异
 *
 * XfAdmin::textDiff([
 *     'old' => $v1,
 *     'new' => $v2,
 *     'mode'=> 'inline',   // inline | split
 * ])
 */
class TextDiff extends Component
{
    /**
     * defaults（protected实例方法）
     *
     * @return array result
     */
    protected function defaults(): array
    {
        return ['old' => '', 'new' => '', 'mode' => 'inline'];
    }

    /**
     * assets（protected实例方法）
     *
     * @return array result
     */
    protected function assets(): array
    {
        return ['diff'];
    }

    /**
     * html（protected实例方法）
     *
     * @return string result
     */
    protected function html(): string
    {
        $id = $this->resolveId('diff');
        $mode = $this->get('mode') === 'split' ? 'split' : 'inline';
        $html = '<div'.$this->attrs(['class' => 'xf-diff '.($mode === 'split' ? 'row' : ''), 'id' => $id])
            .' data-xf="diff" data-xf-config="'.$this->escape(json_encode([
                'old' => $this->get('old'),
                'new' => $this->get('new'),
                'mode' => $mode,
            ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?: '{}').'"></div>';

        $js = 'XFAdmin.register("diff",function(el){'
            .'function esc(s){return String(s==null?"":s).replace(/[&<>]/g,function(m){return {"&":"&amp;","<":"&lt;",">":"&gt;"}[m];});}'
            .'var c=JSON.parse(el.getAttribute("data-xf-config")||"{}");'
            // 标量容错：old/new 误传数组/对象时转 JSON 字符串，避免 jsdiff 内部抛异常
            .'function str(v){return typeof v==="string"?v:(v==null?"":(typeof v==="object"?JSON.stringify(v):String(v)));}'
            .'var oldS=str(c.old),newS=str(c.new);'
            .'var cls=el.className.indexOf("row")>=0?"col-md-6":"",out="";'
            // jsdiff 未加载时降级为纯文本展示，不留下空白区域
            .'if(!window.Diff){out=`<pre class="${cls} border p-2">${esc(oldS)}</pre><pre class="${cls} border p-2">${esc(newS)}</pre>`;el.innerHTML=out;return;}'
            .'if(c.mode==="split"){'
            .'var p1=Diff.diffLines(oldS,newS);var h1="";p1.forEach(function(p){if(!p.added)h1+=p.value;});'
            .'var p2=Diff.diffLines(oldS,newS);var h2="";p2.forEach(function(p){if(!p.removed)h2+=p.value;});'
            .'out=`<pre class="${cls} border p-2">${esc(h1)}</pre><pre class="${cls} border p-2">${esc(h2)}</pre>`;'
            .'}else{'
            .'var parts=Diff.diffWordsWithSpace(oldS,newS);var html="";'
            .'parts.forEach(function(p){var t=esc(p.value);if(p.added)html+=`<span class="bg-success-subtle text-success">${t}</span>`;else if(p.removed)html+=`<span class="bg-danger-subtle text-danger text-decoration-line-through">${t}</span>`;else html+=t;});'
            .'out=`<pre class="border p-2">${html}</pre>`;}'
            .'el.innerHTML=out;});';
        XfAdmin::assets()->inlineJs($js, 'xf-diff');

        return $html;
    }
}
