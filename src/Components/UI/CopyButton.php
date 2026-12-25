<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\UI;

use zxf\XfAdmin\Components\Component;

/**
 * 一键复制按钮（原生剪贴板，无外部依赖）
 *
 * XfAdmin::copyButton([
 *     'text' => '复制链接',            // 按钮文案
 *     'value' => 'https://example.com', // 要复制的文本（支持留空改复制页面上 target 指定元素的文本）
 *     'target' => '#api-key',         // 可选：复制目标元素文本（与 value 二选一）
 *     'copied_text' => '已复制',       // 复制成功后的临时文案
 *     'variant' => 'soft-primary',    // 按钮变体
 *     'icon' => 'ti ti-copy',         // 图标（Tabler）
 * ])
 *
 * 交互由 xfadmin.js 的 copyButton widget 接管：优先 navigator.clipboard，
 * 非安全上下文自动降级为 textarea + execCommand，成功后短暂显示 copied_text。
 */
class CopyButton extends Component
{
    protected function defaults(): array
    {
        return [
            'text' => '复制',
            'value' => '',
            'target' => null,
            'copied_text' => '已复制',
            'icon' => 'ti ti-copy',
            'variant' => 'soft-primary',
            'size' => 'sm',
            'title' => null,
        ];
    }

    protected function html(): string
    {
        $value = $this->scalarOpt('value');
        $target = $this->stringOpt('target');
        if ($value === '' && $target === '') {
            // 既没有文本也没有目标，不输出无效按钮
            return '';
        }
        $variant = $this->enum($this->get('variant'), ['primary', 'secondary', 'success', 'danger', 'warning', 'info', 'light', 'dark',
            'soft-primary', 'soft-secondary', 'soft-success', 'soft-danger', 'soft-warning', 'soft-info',
            'outline-primary', 'outline-secondary', 'outline-success', 'outline-danger', 'outline-warning', 'outline-info'], 'soft-primary');
        $size = $this->enum($this->get('size'), ['sm', 'lg'], 'sm');
        $icon = $this->stringOpt('icon');
        $text = $this->scalarOpt('text');
        $title = $this->stringOpt('title') !== '' ? $this->stringOpt('title') : $text;

        return '<button type="button"'.$this->attrs(array_merge([
            'class' => 'btn btn-'.$size.' btn-'.$variant.' xf-copy-btn',
            'title' => $title,
        ], $this->initAttrs('copyButton', [
            'value' => $value,
            'target' => $target !== '' ? $target : null,
            'copied_text' => $this->scalarOpt('copied_text'),
            'text' => $text,
            'icon' => $icon,
        ]))).'>'
            .($icon !== '' ? '<i class="'.$this->escape($icon).' me-1" aria-hidden="true"></i>' : '')
            .'<span data-xf-copy-label>'.$this->escape($text).'</span></button>';
    }
}
