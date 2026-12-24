<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\Table\Columns;

use zxf\XfAdmin\Components\Component;
use zxf\XfAdmin\Components\Table\Column;

/**
 * 表单控件列基类（单元格内的可交互表单元素）
 *
 * 静态 Table 默认只输出「值」，本基类把单元格变成可承载表单元素的容器：
 *
 *   XfAdmin::table(['data' => $rows, 'columns' => [
 *       InputColumn::make('name')->placeholder('请输入姓名'),
 *       SelectColumn::make('status')->options([1 => '启用', 0 => '停用']),
 *       SwitchColumn::make('enabled'),
 *   ]])
 *
 * 三种使用模式：
 *  1. 展示模式（默认）：控件可看可复制，但不变更数据；
 *  2. 行内编辑：配置 endpoint 后，控件变更即向该地址提交（前端按
 *     .xf-cell-input / .xf-cell-select / .xf-cell-switch 自动接管）；
 *  3. 只读：readonly=true（文本类）或 disabled=true（全部类型）时不可修改。
 *
 * 与 DataTable 的关系：DataTable 的行由前端填充，服务端不产出单元格 HTML，
 * 因此本列族天然只作用于静态 Table；DataTable 请用列配置 `render`
 * （input / select / switch / toggle 等前端渲染器），两者语义一致、样式同源。
 */
abstract class FieldColumn extends Column
{
    /**
     * 列默认配置
     *
     * @return array result
     */
    protected function defaults(): array
    {
        return parent::defaults() + [
            'size' => 'sm',           // 控件尺寸：sm | lg | ''（空 = 跟随表格密度）
            'disabled' => false,
            'readonly' => false,
            'placeholder' => null,
            'autocomplete' => 'off',
            'endpoint' => null,   // 行内编辑提交地址，支持 {id} / {field} 占位
            'method' => 'POST',     // POST | PUT | PATCH
            'submit_field' => null,   // 提交时的字段名（默认取列名）
            'pkey' => 'id',         // 行主键字段名（用于 {id} 占位与 data-xf-id）
            'extras' => [],         // 透传给底层表单组件的附加配置
        ];
    }

    /**
     * 子类实现：把行值构造成单元格控件
     *
     * @param  mixed  $value  当前行该字段的值
     * @param  mixed  $row  当前整行数据
     * @param  string  $field  字段名
     * @return Component|string 控件实例或 HTML 片段
     */
    abstract protected function control(mixed $value, mixed $row, string $field): Component|string;

    /** 单元格交互标记类（前端据此接管变更提交，子类按控件类型覆写） */
    protected function inlineClass(): string
    {
        return 'xf-cell-input';
    }

    /**
     * 输出列配置（覆盖 parent 的 cell 渲染器）
     *
     * @return array<string,mixed>
     */
    public function toArray(): array
    {
        $config = parent::toArray();
        $field = $this->name;
        // 闭包绑定 $this，行值经 valueOf 统一取值后再交给子类构造控件
        $config['cell'] = function (mixed $row) use ($field): mixed {
            return $this->renderCell($row, $field);
        };

        return $config;
    }

    /**
     * 渲染单元格：取值 → 构造控件 → 接线行内编辑属性
     *
     * @param  mixed  $row  整行数据
     * @param  string  $field  字段名
     * @return mixed 控件实例 / HTML 片段
     */
    protected function renderCell(mixed $row, string $field): mixed
    {
        $control = $this->control(Column::valueOf($row, $field), $row, $field);
        // 仅在配置 endpoint 时接线：未配置则保持纯展示，不产生任何请求属性
        if ($control instanceof Component && $this->hasInlineEdit()) {
            $control->addClass($this->inlineClass())->attr($this->inlineAttrs($row, $field));
        }

        return $control;
    }

    /** 是否启用行内编辑（endpoint 非空即启用） */
    protected function hasInlineEdit(): bool
    {
        $endpoint = $this->getOption('endpoint');

        return is_string($endpoint) && trim($endpoint) !== '';
    }

    /**
     * 行内编辑数据属性（与前端 xfadmin.js 的单元格提交契约一致）
     *
     * @param  mixed  $row  整行数据
     * @param  string  $field  字段名
     * @return array<string,string> 待合并到控件根节点的属性
     */
    protected function inlineAttrs(mixed $row, string $field): array
    {
        $pkeyValue = Column::valueOf($row, (string) $this->getOption('pkey'));
        $pkeyText = is_scalar($pkeyValue) ? (string) $pkeyValue : '';
        // {id} 占位替换为行主键值，便于统一写 /admin/users/{id}/status 这类地址
        $url = str_replace(['{id}', '{field}'], [$pkeyText, $field], (string) $this->getOption('endpoint'));
        $method = strtoupper((string) $this->getOption('method'));
        if (! in_array($method, ['POST', 'PUT', 'PATCH'], true)) {
            $method = 'POST';
        }

        return [
            'data-xf-url' => $url,
            'data-xf-method' => $method,
            'data-xf-field' => $this->submitField($field),
            'data-xf-id' => $pkeyText,
        ];
    }

    /** 提交字段名（submit_field 为空时取列名） */
    protected function submitField(string $field): string
    {
        $name = $this->getOption('submit_field');

        return is_string($name) && $name !== '' ? $name : $field;
    }

    /** 值转标量文本（数组/对象等不可直接进控件的值统一收敛为 ''） */
    protected function valueText(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * 底层控件的公共配置（子类在此基础上补充自身键）
     *
     * @param  string  $field  字段名
     * @return array<string,mixed>
     */
    protected function baseOptions(string $field): array
    {
        $size = $this->getOption('size');

        return [
            'name' => $this->submitField($field),
            'size' => in_array($size, ['sm', 'lg'], true) ? $size : null,
            'disabled' => (bool) $this->getOption('disabled'),
            'readonly' => (bool) $this->getOption('readonly'),
            'placeholder' => $this->getOption('placeholder'),
            'wrapper' => false,   // 单元格内不渲染 label/外边距，保持行高一致
        ];
    }

    /**
     * 合并 extras（业务侧透传配置优先，可覆盖任何默认键）
     *
     * @param  array<string,mixed>  $options  默认配置
     * @return array<string,mixed>
     */
    protected function withExtras(array $options): array
    {
        $extras = $this->getOption('extras');

        return is_array($extras) ? array_replace($options, $extras) : $options;
    }
}
