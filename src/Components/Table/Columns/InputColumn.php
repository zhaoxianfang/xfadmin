<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\Table\Columns;

use zxf\XfAdmin\Components\Component;
use zxf\XfAdmin\Components\Form\Input;

/**
 * 输入框列（单元格内渲染 text / number / email 等输入控件）
 *
 *   InputColumn::make('name')->placeholder('请输入姓名')
 *   InputColumn::make('price')->type('number')->step('0.01')
 *   InputColumn::make('stock')->endpoint('/admin/goods/{id}/update')   // 变更即提交
 *
 * 渲染完全复用 Form\Input，因此样式、校验态、无障碍接线与表单页 100% 一致。
 */
class InputColumn extends FieldColumn
{
    /**
     * 列默认配置
     *
     * @return array result
     */
    protected function defaults(): array
    {
        return parent::defaults() + [
            'type' => 'text',   // text | number | email | tel | url | password
            'min' => null,
            'max' => null,
            'step' => null,
            'mask' => null,   // inputmask 表达式
            'prepend' => null,
            'append' => null,
        ];
    }

    /**
     * 构造单元格控件
     *
     * @param  mixed  $value  字段值
     * @param  mixed  $row  整行数据
     * @param  string  $field  字段名
     * @return Component result
     */
    protected function control(mixed $value, mixed $row, string $field): Component
    {
        $options = array_replace($this->baseOptions($field), [
            'type' => $this->getOption('type') ?? 'text',
            'value' => $this->valueText($value),
            'min' => $this->getOption('min'),
            'max' => $this->getOption('max'),
            'step' => $this->getOption('step'),
            'mask' => $this->getOption('mask'),
            'prepend' => $this->getOption('prepend'),
            'append' => $this->getOption('append'),
            'autocomplete' => $this->getOption('autocomplete'),
        ]);

        return new Input($this->withExtras($options));
    }
}
