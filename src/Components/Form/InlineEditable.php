<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\Form;

use zxf\XfAdmin\Components\Component;

/**
 * 行内可编辑文本（点击即编辑，Enter 保存，Esc 取消，原生实现）
 *
 * XfAdmin::inlineEditable([
 *     'value' => '默认部门名称',       // 初始文本
 *     'name' => 'department_name',   // 隐藏字段名（便于随表单提交）
 *     'placeholder' => '请输入名称',   // 空值提示
 *     'icon' => 'ti ti-pencil',      // 编辑图标
 *     'max_length' => 60,            // 最大字数
 * ])
 *
 * 保存时派发浏览器事件 xf:inline-save（detail: {name, value, old}）；
 * 若配置了 name，会同步更新同容器内的隐藏 input 值。
 */
class InlineEditable extends Component
{
    protected function defaults(): array
    {
        return [
            'value' => '',
            'name' => '',
            'placeholder' => '点击编辑…',
            'icon' => 'ti ti-pencil',
            'max_length' => 80,
        ];
    }

    protected function html(): string
    {
        $value = $this->scalarOpt('value');
        $name = $this->stringOpt('name');
        $placeholder = $this->scalarOpt('placeholder', '点击编辑…');
        $icon = $this->stringOpt('icon');
        $maxLength = $this->intOpt('max_length', 80);

        $html = '<span'.$this->attrs(array_merge([
            'class' => 'xf-inline-edit d-inline-flex align-items-center gap-1',
        ], $this->initAttrs('inlineEditable', [
            'name' => $name !== '' ? $name : null,
            'max_length' => $maxLength,
        ]))).'>';
        $html .= '<span class="xf-inline-edit-value'.($value === '' ? ' text-muted' : '').'" data-xf-inline-value tabindex="0" role="button" aria-label="点击编辑">'
            .($value !== '' ? $this->escape($value) : $this->escape($placeholder)).'</span>';
        $html .= '<input type="text" class="form-control form-control-sm xf-inline-edit-input d-none" data-xf-inline-input'
            .' value="'.$this->escape($value).'" placeholder="'.$this->escape($placeholder).'" aria-label="编辑内容"'
            .' maxlength="'.$maxLength.'">';
        if ($name !== '') {
            $html .= '<input type="hidden" name="'.$this->escape($name).'" data-xf-inline-hidden value="'.$this->escape($value).'">';
        }
        if ($icon !== '') {
            $html .= '<button type="button" class="btn btn-sm btn-link text-muted p-0" data-xf-inline-trigger title="编辑" aria-label="编辑">'
                .'<i class="'.$this->escape($icon).'" aria-hidden="true"></i></button>';
        }

        return $html.'</span>';
    }
}
