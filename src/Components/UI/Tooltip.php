<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\UI;

use zxf\XfAdmin\Components\Component;
use zxf\XfAdmin\Support\Html;

/**
 * 文字提示（Bootstrap Tooltip）
 *
 * XfAdmin::tooltip([
 *     'text'        => '按钮文字',          // 触发元素内容（默认按 HTML 输出；传入用户输入时开启 escape_text）
 *     'title'       => '这是提示内容',
 *     'placement'   => 'top',             // top|bottom|left|right
 *     'tag'         => 'button',          // 触发元素标签
 *     'class'       => 'btn btn-primary',
 *     'html'        => false,             // title 是否允许 HTML
 *     'escape_text' => false,             // true 时对 text 做 HTML 转义（推荐用于动态数据）
 *     'trigger'     => null,              // hover focus click
 * ])
 *
 * 前端由 xfadmin.js 统一初始化 [data-bs-toggle="tooltip"]，无需重复实例化。
 */
class Tooltip extends Component
{
    /**
     * defaults（protected实例方法）
     *
     * @return array result
     */
    protected function defaults(): array
    {
        return [
            'text' => '',
            'title' => '',
            'placement' => 'top',
            'tag' => 'button',
            'class' => 'btn btn-secondary',
            'html' => false,
            'escape_text' => false,
            'trigger' => null,
            'custom_class' => null,
        ];
    }

    /**
     * html（protected实例方法）
     *
     * @return string result
     */
    protected function html(): string
    {
        $tag = preg_replace('/[^a-z0-9]/i', '', $this->stringOpt('tag')) ?: 'button';
        $attrs = [
            'class' => Html::cls($this->get('class')),
            'data-bs-toggle' => 'tooltip',
            // placement 白名单（Bootstrap data-bs-placement），非法值回退默认 top
            'data-bs-placement' => $this->enum($this->get('placement'), self::ENUM_PLACEMENT, 'top'),
            'title' => $this->escape($this->get('title')),
        ];
        if ($this->get('html')) {
            $attrs['data-bs-html'] = 'true';
        }
        if ($this->get('trigger')) {
            $attrs['data-bs-trigger'] = $this->escape($this->get('trigger'));
        }
        if ($this->get('custom_class')) {
            $attrs['data-bs-custom-class'] = $this->escape($this->get('custom_class'));
        }
        if ($tag === 'button') {
            $attrs['type'] = 'button';
        } elseif ($tag === 'a') {
            // 与同包 Popover 对齐：a 标签触发元素补 role=button + tabindex=0，保证可聚焦与按钮语义
            $attrs['tabindex'] = '0';
            $attrs['role'] = 'button';
        }

        $text = $this->get('escape_text') ? $this->escape($this->get('text')) : $this->raw($this->get('text'));

        return '<'.$tag.$this->attrs($attrs).'>'.$text.'</'.$tag.'>';
    }
}
