<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\UI;

use zxf\XfAdmin\Components\Component;

/**
 * 明暗主题切换按钮（原生 JS，写入 localStorage 与 data-bs-theme）
 *
 * 切换后派发 `xf:theme-change` 自定义事件（detail 含 theme），
 * 同页多个切换按钮自动保持同步，刷新后沿用上次选择。
 *
 * XfAdmin::themeSwitcher([
 *     'default' => 'auto',   // auto | light | dark（首次访问时的默认主题）
 *     'text' => '切换主题',  // 按钮文案（可选，留空则只显示图标）
 *     'storage_key' => 'xf-theme',
 * ])
 */
class ThemeSwitcher extends Component
{
    protected function defaults(): array
    {
        return [
            'default' => 'auto',
            'text' => '',
            'storage_key' => 'xf-theme',
        ];
    }

    protected function html(): string
    {
        $text = $this->scalarOpt('text');

        return '<button type="button"'.$this->attrs(array_merge([
            'class' => 'btn btn-sm btn-outline-secondary xf-theme-switch',
            'title' => '切换明暗主题',
            'aria-label' => '切换明暗主题',
        ], $this->initAttrs('themeSwitch', [
            'default' => $this->enum($this->get('default'), ['auto', 'light', 'dark'], 'auto'),
            'storage_key' => $this->stringOpt('storage_key') !== '' ? $this->stringOpt('storage_key') : 'xf-theme',
        ]))).'>'
            .'<i class="ti ti-sun-moon" data-xf-theme-icon aria-hidden="true"></i>'
            .($text !== '' ? ' <span class="ms-1" data-xf-theme-text>'.$this->escape($text).'</span>' : '')
            .'</button>';
    }
}
