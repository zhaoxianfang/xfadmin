<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\Table\Columns;

use zxf\XfAdmin\Components\Component;
use zxf\XfAdmin\Components\UI\Toggle;

/**
 * 状态开关列（单元格内渲染 Bootstrap form-switch）
 *
 *   SwitchColumn::make('enabled')                                   // 纯展示
 *   SwitchColumn::make('enabled')->endpoint('/admin/users/{id}')     // 变更即提交
 *   SwitchColumn::make('status')->on('1')->off('0')->variant('success')
 *
 * 与 DataTable 的 `switch` 渲染器语义一致（on/off 值、data-xf-url 契约相同），
 * 因此同一套前端提交逻辑可同时服务静态表格与 DataTable。
 */
class SwitchColumn extends FieldColumn
{
    /**
     * 列默认配置
     *
     * @return array result
     */
    protected function defaults(): array
    {
        return parent::defaults() + [
            'on' => '1',    // 开启值
            'off' => '0',   // 关闭值
            'variant' => 'primary',
            'label' => '',     // 开关右侧文案（单元格内通常留空）
        ];
    }

    /**
     * 单元格交互标记类（前端按 .xf-cell-switch 接管变更）
     *
     * @return string result
     */
    protected function inlineClass(): string
    {
        return 'xf-cell-switch';
    }

    /**
     * 构造单元格控件
     *
     * 开关没有 readonly 语义，故显式剔除 baseOptions 的 readonly 键，
     * 避免把无效配置透传给 Toggle（保持「不产生无效参数」的约定）。
     *
     * @param  mixed  $value  字段值
     * @param  mixed  $row  整行数据
     * @param  string  $field  字段名
     * @return Component result
     */
    protected function control(mixed $value, mixed $row, string $field): Component
    {
        $on = $this->getOption('on');
        $options = $this->baseOptions($field);
        unset($options['readonly'], $options['placeholder']);
        $options = array_replace($options, [
            'checked' => (string) $this->valueText($value) === (string) $on || $this->truthy($value),
            'value' => $this->valueText($on),
            'variant' => $this->getOption('variant') ?? 'primary',
            'label' => (string) $this->getOption('label'),
        ]);
        // 行内编辑属性必须落在内部 input 上（前端事件委托检查的是 input 的类名）
        if ($this->hasInlineEdit()) {
            $options['input_class'] = $this->inlineClass();
            $options['input_attrs'] = array_merge($this->inlineAttrs($row, $field), [
                'data-xf-on' => $this->valueText($on),
                'data-xf-off' => $this->valueText($this->getOption('off')),
            ]);
        }

        return new Toggle($this->withExtras($options));
    }
}
