<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\Table\Columns;

use zxf\XfAdmin\Components\Component;
use zxf\XfAdmin\Components\Form\Textarea;

/**
 * 多行文本列（单元格内渲染 textarea）
 *
 *   TextareaColumn::make('remark')->rows(2)
 *   TextareaColumn::make('memo')->rows(3)->endpoint('/admin/orders/{id}/memo')
 *
 * 默认 rows=2：单元格高度需要与相邻行协调，行数过多会把整行撑高。
 */
class TextareaColumn extends FieldColumn
{
    /**
     * 列默认配置
     *
     * @return array result
     */
    protected function defaults(): array
    {
        return parent::defaults() + [
            'rows' => 2,
            'maxlength' => null,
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
            'rows' => (int) $this->getOption('rows'),
            'maxlength' => $this->getOption('maxlength'),
            'value' => $this->valueText($value),
        ]);

        return new Textarea($this->withExtras($options));
    }
}
