<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\Table;

use Closure;
use zxf\XfAdmin\Components\Component;
use zxf\XfAdmin\Support\Html;

/**
 * 静态表格（多种渲染风格）
 *
 * XfAdmin::table([
 *     'columns' => [
 *         'name' => '姓名',
 *         'age'  => ['label' => '年龄', 'class' => 'text-center'],
 *         'op'   => ['label' => '操作', 'format' => fn ($row) => '<a href="/edit/' . $row['id'] . '">编辑</a>', 'raw' => true],
 *     ],
 *     'data'    => [['id'=>1,'name'=>'张三','age'=>20], ...],
 *     'striped' => true, 'hover' => true, 'bordered' => false, 'sm' => false,
 *     'variant' => null,          // dark|light|primary...  => table-*
 *     'responsive' => true,
 *     'caption' => null,
 *     'empty'   => '暂无数据',
 * ])
 */
class Table extends Component
{
    /**
     * defaults（protected实例方法）
     *
     * @return array result
     */
    protected function defaults(): array
    {
        return [
            'columns' => [],
            'data' => [],
            'striped' => false,
            'striped_cols' => false,
            'hover' => false,
            'bordered' => false,
            'borderless' => false,
            'sm' => false,
            'align_middle' => false,
            'centered' => false,
            'nowrap' => false,
            'density' => null,   // 行间距密度：comfortable | default（默认）| compact
            'variant' => null,
            'head_variant' => null,   // light|dark => table-*
            'responsive' => true,
            'caption' => null,
            'empty' => '暂无数据',
            'row_attrs' => null,   // fn($row): array
        ];
    }

    /** 规范化列定义（兼容 DataTables 原生风格与 Column 对象，统一产出数组配置） */
    protected function columns(): array
    {
        $columns = [];
        foreach ((array) $this->get('columns', []) as $key => $col) {
            // 列对象（Column 抽象，含各 Columns\* 子类）：统一转为数组配置，
            // 后续渲染路径完全不变，因此数组写法与对象写法可任意混用
            if ($col instanceof Column) {
                $col = $col->toArray();
                if (($col['visible'] ?? null) === false) {
                    continue;
                }
                $key = is_int($key) ? ($col['key'] ?? '') : $key;
            }
            if (is_int($key)) {
                $col = is_array($col) ? $col : ['key' => $col, 'label' => $col];
                $key = $col['key'] ?? $col['data'] ?? '';
            } elseif (! is_array($col)) {
                $col = ['label' => $col];
            }
            // DataTables 原生风格别名
            if (isset($col['data']) && ! isset($col['key'])) {
                $col['key'] = (string) $col['data'];
            }
            if (isset($col['field']) && ! isset($col['key'])) {
                $col['key'] = (string) $col['field'];
            }
            if (isset($col['title']) && ! isset($col['label'])) {
                $col['label'] = $col['title'];
            }
            if (isset($col['orderable']) && ! isset($col['sortable'])) {
                $col['sortable'] = (bool) $col['orderable'];
            }
            if (isset($col['xfBadges']) && ! isset($col['badges'])) {
                $col['badges'] = $col['xfBadges'];
            }
            if (isset($col['xfTemplate']) && ! isset($col['template'])) {
                $col['template'] = $col['xfTemplate'];
            }
            $col['key'] ??= is_string($key) ? $key : '';
            $col['label'] ??= $col['key'];
            $columns[] = $col;
        }

        return $columns;
    }

    /**
     * cell（protected实例方法）
     *
     * @param  array  $col  col
     * @param  mixed  $row  row
     * @return string result
     */
    protected function cell(array $col, mixed $row): string
    {
        // 1. 单元格渲染器（最高优先级）：可直接返回组件实例 / HTML 串 / 任意值，
        //    使单元格能承载输入框、下拉、开关、链接等表单元素（见 Columns\FieldColumn 族）
        if (array_key_exists('cell', $col)) {
            $renderer = $col['cell'];

            return $this->raw($renderer instanceof Closure ? $renderer($row) : $renderer);
        }
        // 2. 值格式化
        $format = $col['format'] ?? null;
        if ($format instanceof Closure) {
            $value = $format($row);

            return ! empty($col['raw']) || ! is_scalar($value) ? $this->raw($value) : $this->escape($value);
        }
        $value = is_array($row) ? Html::get($row, (string) $col['key']) : ($row->{$col['key']} ?? null);

        return ! empty($col['raw']) ? $this->raw($value) : $this->escape($value);
    }

    /**
     * table Class（protected实例方法）
     *
     * @return string result
     */
    protected function tableClass(): string
    {
        return Html::cls('table', [
            'table-striped' => $this->get('striped'),
            'table-striped-columns' => $this->get('striped_cols'),
            'table-hover' => $this->get('hover'),
            'table-bordered' => $this->get('bordered'),
            'table-borderless' => $this->get('borderless'),
            'table-sm' => $this->get('sm'),
            'align-middle' => $this->get('align_middle'),
            'table-centered' => $this->get('centered'),
            'table-nowrap' => $this->get('nowrap'),
        ], $this->get('variant') ? 'table-'.$this->enum($this->get('variant'), ['light', 'dark', 'primary', 'secondary', 'success', 'danger', 'warning', 'info', 'striped', 'striped-dark'], 'light') : '')
            .$this->densityClass();
    }

    /**
     * 密度类（内边距由 xfadmin.css 的 --xf-cell-pad-* 变量驱动）
     *
     * @return string result 形如 " xf-table-compact"；标准密度返回空串
     */
    protected function densityClass(): string
    {
        $density = $this->get('density');
        if ($density === 'compact') {
            return ' xf-table-compact';
        }
        if ($density === 'comfortable') {
            return ' xf-table-comfortable';
        }

        return '';
    }

    /**
     * html（protected实例方法）
     *
     * @return string result
     */
    protected function html(): string
    {
        $columns = $this->columns();
        $data = (array) $this->get('data', []);

        $html = '<table'.$this->attrs(['class' => $this->tableClass()]).'>';
        if ($this->get('caption')) {
            $html .= '<caption>'.$this->escape($this->get('caption')).'</caption>';
        }
        $html .= '<thead'.($this->get('head_variant') ? ' class="table-'.$this->enum($this->get('head_variant'), ['light', 'dark', 'primary', 'secondary', 'success', 'danger', 'warning', 'info', 'striped', 'striped-dark'], 'light').'"' : '').'><tr>';
        foreach ($columns as $col) {
            $attrs = ['class' => $col['class'] ?? null, 'scope' => 'col'];
            if (isset($col['width'])) {
                // 列宽走 cssLen 白名单校验（防 "10px;position:fixed" 分号注入），非法/空则不输出 width
                $width = $this->cssLen($col['width'], '');
                if ($width !== '') {
                    $attrs['style'] = 'width:'.$width.';';
                }
            }
            // 表头文案允许传组件实例 / 闭包（与正文 text() 槽位语义一致），字符串一律转义
            $html .= '<th'.Html::attrs($attrs).'>'.$this->text($col['label'] ?? '').'</th>';
        }
        $html .= '</tr></thead><tbody>';

        if ($data === []) {
            // max(1,...) 兜底：无列时 colspan=0 是非法 HTML
            $html .= '<tr><td colspan="'.max(1, count($columns)).'" class="text-center text-muted py-4">'.$this->escape($this->get('empty')).'</td></tr>';
        }
        $rowAttrs = $this->get('row_attrs');
        foreach ($data as $row) {
            $attrs = $rowAttrs instanceof Closure ? (array) $rowAttrs($row) : [];
            $html .= '<tr'.Html::attrs($attrs).'>';
            foreach ($columns as $col) {
                $html .= '<td'.Html::attrs(['class' => $col['cell_class'] ?? null]).'>'.$this->cell($col, $row).'</td>';
            }
            $html .= '</tr>';
        }
        $html .= '</tbody></table>';

        if ($this->get('responsive')) {
            $html = '<div class="table-responsive">'.$html.'</div>';
        }

        return $html;
    }
}
