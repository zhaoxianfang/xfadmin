<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\Form;

use zxf\XfAdmin\Components\Component;
use zxf\XfAdmin\Support\Html;

/**
 * 带实时字数统计的输入框 / 文本域（原生 JS）
 *
 * 常用于标题、简介、备注等有长度限制的表单字段：实时显示「已输入 / 上限」，
 * 超限时高亮提示并派发 `xf:char-limit` 自定义事件，不依赖任何插件。
 *
 * XfAdmin::characterCounter([
 *     'label' => '简介',
 *     'name' => 'summary',
 *     'type' => 'textarea',   // text | textarea
 *     'value' => '',
 *     'max' => 120,           // 字数上限（0 = 不限制；超限高亮并派发 xf:char-limit）
 *     'min' => 0,             // 最少字数（不足高亮并派发 xf:char-min）
 *     'rows' => 3,            // textarea 行数
 *     'placeholder' => '请输入简介',
 *     'hint' => '建议 20~120 字',
 * ])
 *
 * 注意：刻意不设置原生 maxlength，否则浏览器会直接截断输入，
 * 用户看不到超限提示，xf:char-limit 事件也无法触发。
 */
class CharacterCounter extends Component
{
    protected function defaults(): array
    {
        return [
            'label' => '',
            'name' => '',
            'type' => 'text',
            'value' => '',
            'max' => 120,
            'min' => 0,
            'rows' => 3,
            'placeholder' => '',
            'hint' => '',
            'required' => false,
            'disabled' => false,
        ];
    }

    protected function html(): string
    {
        $name = $this->stringOpt('name');
        $type = $this->enum($this->get('type'), ['text', 'textarea'], 'text');
        $max = max(0, $this->intOpt('max', 120));
        $min = max(0, $this->intOpt('min', 0));
        $value = $this->scalarOpt('value');
        $label = $this->scalarOpt('label');
        $hint = $this->scalarOpt('hint');
        $controlId = $this->resolveId('xf-char');
        $counterId = $controlId.'-count';

        $attrs = [
            'class' => 'form-control',
            'id' => $controlId,
            'name' => $name !== '' ? $name : null,
            'placeholder' => $this->stringOpt('placeholder'),
            'required' => $this->get('required') ? 'required' : null,
            'disabled' => $this->get('disabled') ? 'disabled' : null,
            'aria-describedby' => $counterId,
            'data-xf-char-input' => '',
        ];
        $control = $type === 'textarea'
            ? '<textarea'.Html::attrs($attrs + ['rows' => max(1, min(20, $this->intOpt('rows', 3)))]).'>'.$this->escape($value).'</textarea>'
            : '<input type="text"'.Html::attrs($attrs + ['value' => $value]).'>';

        $labelHtml = $label !== '' ? '<label class="form-label" for="'.$this->escape($controlId).'">'.$this->escape($label).'</label>' : '';
        $hintHtml = $hint !== '' ? '<div class="form-text">'.$this->escape($hint).'</div>' : '';

        return '<div'.$this->attrs(array_merge([
            'class' => 'xf-char-counter-wrap',
        ], $this->initAttrs('charCounter', [
            'max' => $max,
            'min' => $min,
        ]))).'>'
            .$labelHtml.$control
            .'<div class="d-flex justify-content-between align-items-center mt-1">'
            .$hintHtml
            .'<small id="'.$this->escape($counterId).'" class="xf-char-counter text-muted ms-auto" data-xf-char-count aria-live="polite"></small>'
            .'</div></div>';
    }
}
