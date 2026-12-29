<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\Layout;

use zxf\XfAdmin\Components\Component;

/**
 * 返回顶部按钮（滚动超过阈值才显示，原生实现）
 *
 * XfAdmin::scrollToTop([
 *     'offset' => 240,       // 超过多少像素显示（默认 240）
 *     'icon' => 'ti ti-arrow-up',
 *     'text' => '',          // 可选文字，留空只显示图标
 *     'variant' => 'primary',
 * ])
 *
 * 点击后平滑滚动到顶部，并派发浏览器事件 xf:scroll-top。
 * 固定在页面右下角，不占用内容布局；同一页面放多个实例也互不干扰。
 */
class ScrollToTop extends Component
{
    protected function defaults(): array
    {
        return [
            'offset' => 240,
            'icon' => 'ti ti-arrow-up',
            'text' => '',
            'variant' => 'primary',
            'title' => '返回顶部',
        ];
    }

    protected function html(): string
    {
        $offset = $this->intOpt('offset', 240);
        $icon = $this->stringOpt('icon');
        $text = $this->scalarOpt('text');
        $title = $this->scalarOpt('title', '返回顶部');
        $variant = $this->enum($this->get('variant'), [
            'primary', 'secondary', 'success', 'danger', 'warning', 'info', 'dark',
            'soft-primary', 'soft-secondary', 'soft-success', 'soft-danger', 'soft-warning', 'soft-info',
        ], 'primary');

        return '<button type="button"'.$this->attrs(array_merge([
            'class' => 'btn btn-'.$variant.' xf-scroll-top',
            'title' => $title,
            'aria-label' => $title,
        ], $this->initAttrs('scrollToTop', ['offset' => $offset]))).'>'
            .($icon !== '' ? '<i class="'.$this->escape($icon).'" aria-hidden="true"></i>' : '')
            .($text !== '' ? '<span class="ms-1">'.$this->escape($text).'</span>' : '')
            .'</button>';
    }
}
