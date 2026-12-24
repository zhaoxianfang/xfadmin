<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\Table\Columns;

use zxf\XfAdmin\Components\Component;
use zxf\XfAdmin\Components\Form\Select;

/**
 * 下拉选择列（单元格内渲染原生 select，可增强为 select2 / 多选）
 *
 *   SelectColumn::make('status')->options([1 => '启用', 0 => '停用'])
 *   SelectColumn::make('roles')->options($map)->multiple()->enhance('select2')
 *   SelectColumn::make('status')->endpoint('/admin/users/{id}/status')
 *
 * 注意：单元格下拉的交互契约与「表单页下拉」不同 —— 单元格不需要 label 与外层间距，
 * 故统一 wrapper=false；变更提交属性由 FieldColumn 的行内编辑逻辑统一接线。
 */
class SelectColumn extends FieldColumn
{
    /**
     * 列默认配置
     *
     * @return array result
     */
    protected function defaults(): array
    {
        return parent::defaults() + [
            'options' => [],   // value => label
            'groups' => [],   // 分组选项：[['label' => '', 'options' => []]]
            'multiple' => false,
            'enhance' => null,   // select2 | choices
            'enhance_options' => [],
        ];
    }

    /**
     * 单元格交互标记类（前端按 .xf-cell-select 接管变更）
     *
     * @return string result
     */
    protected function inlineClass(): string
    {
        return 'xf-cell-select';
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
            'options' => (array) $this->getOption('options'),
            'groups' => (array) $this->getOption('groups'),
            'multiple' => (bool) $this->getOption('multiple'),
            'enhance' => $this->getOption('enhance'),
            'enhance_options' => (array) $this->getOption('enhance_options'),
            'value' => $this->valueText($value),
        ]);
        // 单元格下拉宽度固定，避免 select2 初始化后撑破列宽
        $options['class'] = trim('xf-cell-control '.($options['class'] ?? ''));

        return new Select($this->withExtras($options));
    }
}
