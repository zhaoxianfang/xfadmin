<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\UI;

use zxf\XfAdmin\Components\Component;
use zxf\XfAdmin\Support\Html;

/**
 * 键值对列表（紧凑定义列表，适配详情页 / 抽屉 / 侧栏中的「字段：值」展示）
 *
 * 与 DescriptionList 的区别：DescriptionList 基于 Bootstrap `.row/.col-*` 网格，
 * 适合横向多列排版；KeyValueList 基于 `<dl>` 定义列表，更适合纵向紧凑排列、
 * 支持值右键「操作」（如复制）、以及空值占位符。
 *
 * XfAdmin::keyValueList([
 *     'items' => [
 *         ['label' => '订单号', 'value' => 'ORD-20260101'],
 *         ['label' => '状态', 'value' => '已支付', 'badge' => 'success'],
 *         ['label' => '备注', 'value' => null],      // null/空 → 显示 empty 占位
 *     ],
 *     'striped' => true,           // 斑马纹行
 *     'empty'   => '-',            // 空值占位（默认 '—'）
 *     'label_width' => '140px',    // 标签列宽（CSS 长度）
 * ])
 */
class KeyValueList extends Component
{
    /**
     * defaults（protected实例方法）
     *
     * @return array result
     */
    protected function defaults(): array
    {
        return [
            'items' => [],
            'striped' => false,
            'empty' => '—',
            'label_width' => null,   // 固定标签列宽（CSS 长度，如 '140px'）；null 自适应
        ];
    }

    /**
     * html（protected实例方法）
     *
     * @return string result
     */
    protected function html(): string
    {
        $items = $this->arrayOpt('items');
        if ($items === []) {
            return '';
        }

        $empty = $this->stringOpt('empty', '—');
        $striped = (bool) $this->get('striped');
        $labelWidth = $this->cssLen($this->get('label_width'));
        $rowIndex = 0;

        $html = '<dl'.$this->attrs(['class' => Html::cls('xf-kv mb-0', $striped ? 'xf-kv-striped' : '')]).'>';
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $label = $item['label'] ?? '';
            $value = $item['value'] ?? null;
            $badge = $item['badge'] ?? null;

            $rowClass = $striped && $rowIndex % 2 === 1 ? 'xf-kv-row xf-kv-row-alt' : 'xf-kv-row';
            $html .= '<div class="d-flex '.$rowClass.'">';
            $labelStyle = $labelWidth !== '' ? ' style="flex:0 0 '.$labelWidth.';max-width:'.$labelWidth.'"' : '';
            $html .= '<dt class="xf-kv-label text-muted px-3 py-2"'.$labelStyle.'>'.$this->escape($label).'</dt>';
            $html .= '<dd class="xf-kv-value flex-grow-1 px-3 py-2 mb-0">';

            if ($badge !== null) {
                $variant = $this->enum($badge, self::ENUM_VARIANT, 'secondary');
                $html .= '<span class="badge rounded-pill bg-'.$variant.'-subtle text-'.$variant.'">'
                    .$this->escape($value === null || $value === '' ? $empty : $value).'</span>';
            } elseif ($value === null || $value === '') {
                $html .= '<span class="text-muted">'.$this->escape($empty).'</span>';
            } elseif (is_scalar($value)) {
                $html .= $this->escape($value);
            } else {
                $html .= $this->escape(is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE) : '');
            }
            $html .= '</dd></div>';
            $rowIndex++;
        }

        return $html.'</dl>';
    }
}
