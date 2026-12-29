<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\Data;

use zxf\XfAdmin\Components\Component;

/**
 * 已选筛选条件标签栏（可逐项移除 / 一键清空，原生实现）
 *
 * XfAdmin::filterChipBar([
 *     'items' => [
 *         ['label' => '状态：启用', 'key' => 'status', 'value' => '1'],
 *         ['label' => '部门：研发部', 'key' => 'dept', 'value' => 'dev'],
 *     ],
 *     'show_clear' => true,
 *     'clear_text' => '清空筛选',
 * ])
 *
 * 也支持简写：'items' => ['关键词：XfAdmin', '状态：启用']。
 * 移除一项派发 xf:filter-remove（detail: {key, value, label}），
 * 清空派发 xf:filter-clear，便于与表格搜索联动。
 */
class FilterChipBar extends Component
{
    protected function defaults(): array
    {
        return [
            'items' => [],
            'show_clear' => true,
            'clear_text' => '清空筛选',
            'empty_text' => '暂无筛选条件',
            'variant' => 'soft-primary',
        ];
    }

    protected function html(): string
    {
        $items = $this->arrayOpt('items');
        $variant = $this->enum($this->get('variant'), [
            'primary', 'secondary', 'success', 'danger', 'warning', 'info', 'dark',
            'soft-primary', 'soft-secondary', 'soft-success', 'soft-danger', 'soft-warning', 'soft-info',
        ], 'soft-primary');
        $clearText = $this->scalarOpt('clear_text', '清空筛选');
        $emptyText = $this->scalarOpt('empty_text', '暂无筛选条件');

        $html = '<div'.$this->attrs(array_merge([
            'class' => 'xf-filter-chips d-flex flex-wrap align-items-center gap-2',
        ], $this->initAttrs('filterChipBar'))).'>';

        if ($items === []) {
            return $html.'<span class="text-muted small">'.$this->escape($emptyText).'</span></div>';
        }

        foreach ($items as $item) {
            if (is_array($item)) {
                $label = $this->scalarText($item['label'] ?? $item['text'] ?? '');
                $key = $this->scalarText($item['key'] ?? '');
                $value = $this->scalarText($item['value'] ?? '');
            } else {
                $label = $this->scalarText($item);
                $key = '';
                $value = '';
            }
            if ($label === '') {
                continue;
            }
            $html .= '<span class="badge btn-'.$variant.' xf-filter-chip d-inline-flex align-items-center gap-1 py-2 px-2"'
                .' data-key="'.$this->escape($key).'" data-value="'.$this->escape($value).'" data-label="'.$this->escape($label).'">'
                .'<span>'.$this->escape($label).'</span>'
                .'<button type="button" class="btn-close btn-close-white xf-filter-chip-close" style="font-size:.55rem"'
                .' aria-label="移除 '.$this->escape($label).'" title="移除"></button></span>';
        }

        if ($this->get('show_clear') !== false) {
            $html .= '<button type="button" class="btn btn-sm btn-link text-decoration-none p-0" data-xf-filter-clear>'
                .$this->escape($clearText).'</button>';
        }

        return $html.'</div>';
    }
}
