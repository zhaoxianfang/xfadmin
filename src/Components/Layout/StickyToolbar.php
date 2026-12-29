<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\Layout;

use zxf\XfAdmin\Components\Component;

/**
 * 吸顶工具条（列表/详情页滚动时保持操作按钮可见，原生 JS）
 *
 * 用一个 1px 探针元素判断工具条是否吸附到顶部，吸附后追加 `is-stuck`
 * 类显示阴影，并派发 `xf:sticky-change` 自定义事件（detail 含 stuck、el）。
 *
 * XfAdmin::stickyToolbar([
 *     'top' => '0px',      // 吸顶偏移量（须为合法 CSS 长度）
 *     'content' => '<button class="btn btn-primary">新建</button>',
 * ])
 */
class StickyToolbar extends Component
{
    protected function defaults(): array
    {
        return [
            'top' => '0px',
            'content' => '',
        ];
    }

    protected function html(): string
    {
        $top = $this->cssLen($this->get('top'), '0px');
        $style = 'top:'.$top.';';

        return '<div'.$this->attrs([
            'class' => 'xf-sticky-bar d-flex flex-wrap align-items-center gap-2',
            'style' => $style,
        ]).' data-xf="stickyBar">'
            .'<span class="xf-sticky-sentinel" aria-hidden="true" style="position:absolute;top:'.$top.';height:1px;width:1px;pointer-events:none"></span>'
            .$this->raw($this->get('content'))
            .'</div>';
    }
}
