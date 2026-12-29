<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\UI;

use zxf\XfAdmin\Components\Component;

/**
 * 二次确认按钮（点击一次进入确认态，限时内再点一次才执行，原生实现）
 *
 * XfAdmin::confirmButton([
 *     'text' => '删除',              // 默认文案
 *     'confirm_text' => '确认删除？',  // 第一次点击后的确认文案
 *     'icon' => 'ti ti-trash',       // 默认图标
 *     'variant' => 'soft-danger',    // 按钮变体
 *     'url' => '/admin/users/5',     // 确认后跳转地址（留空则只派发 xf:confirm 事件）
 *     'timeout' => 3000,             // 确认态保持毫秒数，超时自动恢复
 * ])
 *
 * 与 ConfirmDialog 的区别：本组件不弹窗，适合表格行内的轻量化危险操作。
 * 确认时派发浏览器事件 xf:confirm（detail: {url}），便于自行接管逻辑。
 */
class ConfirmButton extends Component
{
    protected function defaults(): array
    {
        return [
            'text' => '确认',
            'confirm_text' => '再点一次确认',
            'icon' => 'ti ti-check',
            'variant' => 'soft-danger',
            'size' => 'sm',
            'url' => '',
            'timeout' => 3000,
            'title' => '',
        ];
    }

    protected function html(): string
    {
        $text = $this->scalarOpt('text', '确认');
        $confirmText = $this->scalarOpt('confirm_text', '再点一次确认');
        $icon = $this->stringOpt('icon');
        $variant = $this->enum($this->get('variant'), [
            'primary', 'secondary', 'success', 'danger', 'warning', 'info', 'light', 'dark',
            'soft-primary', 'soft-secondary', 'soft-success', 'soft-danger', 'soft-warning', 'soft-info',
            'outline-primary', 'outline-secondary', 'outline-success', 'outline-danger', 'outline-warning', 'outline-info',
        ], 'soft-danger');
        $size = $this->enum($this->get('size'), ['sm', 'lg'], 'sm');
        $url = $this->stringOpt('url');
        $title = $this->stringOpt('title') !== '' ? $this->stringOpt('title') : $text;

        $attrs = array_merge([
            'class' => 'btn btn-'.$size.' btn-'.$variant.' xf-confirm-btn',
            'title' => $title,
        ], $this->initAttrs('confirmButton', [
            'text' => $text,
            'confirm_text' => $confirmText,
            'icon' => $icon,
            'url' => $url !== '' ? $url : null,
            'timeout' => $this->intOpt('timeout', 3000),
        ]));

        return '<button type="button"'.$this->attrs($attrs).'>'
            .($icon !== '' ? '<i class="'.$this->escape($icon).' me-1" aria-hidden="true"></i>' : '')
            .'<span data-xf-confirm-label>'.$this->escape($text).'</span></button>';
    }
}
