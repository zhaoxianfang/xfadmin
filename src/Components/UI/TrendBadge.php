<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\UI;

use zxf\XfAdmin\Components\Component;
use zxf\XfAdmin\Support\Html;

/**
 * 涨跌趋势徽标（箭头 + 百分比，语义色自动判定）
 *
 * 适合放在指标卡、统计块、表格数值旁展示环比/同比变化：
 *   XfAdmin::trendBadge(['value' => 12.5])              // ▲ 12.5%（绿，上升）
 *   XfAdmin::trendBadge(['value' => -3.2, 'suffix' => '%'])  // ▼ 3.2%（红，下降）
 *   XfAdmin::trendBadge(['value' => 0])                 // 持平（灰）
 *
 * 颜色约定（遵循中国股市习惯之外的后台通用语义：上升=success，下降=danger）：
 *   - 数值 > 0 → success + 上箭头；< 0 → danger + 下箭头；= 0 → secondary + 横线
 *   - 可传 `up_is_good` => false 反转语义（如「成本上升」用 danger）
 *
 * XfAdmin::trendBadge([
 *     'value'      => 12.5,         // 变化数值（正/负/0）
 *     'suffix'     => '%',          // 后缀（默认 %）
 *     'prefix'     => '',           // 前缀（如 '+' 自动给正数加 '+'）
 *     'label'      => '',           // 附加说明（如 '较上周'）
 *     'up_is_good' => true,         // true=上升为绿；false=上升为红（成本类指标）
 *     'soft'       => true,         // 浅底徽标（bg-*-subtle）；false=纯文字
 * ])
 */
class TrendBadge extends Component
{
    /**
     * defaults（protected实例方法）
     *
     * @return array result
     */
    protected function defaults(): array
    {
        return [
            'value' => 0,
            'suffix' => '%',
            'prefix' => null,
            'label' => '',
            'up_is_good' => true,
            'soft' => true,
            'decimals' => 1,
        ];
    }

    /**
     * html（protected实例方法）
     *
     * @return string result
     */
    protected function html(): string
    {
        $value = $this->get('value');
        if (! is_numeric($value)) {
            return '';
        }
        $number = (float) $value;
        $upIsGood = (bool) $this->get('up_is_good');
        $decimals = max(0, min(4, $this->intOpt('decimals', 1)));

        if ($number > 0) {
            $variant = $upIsGood ? 'success' : 'danger';
            $direction = 'up';
        } elseif ($number < 0) {
            $variant = $upIsGood ? 'danger' : 'success';
            $direction = 'down';
        } else {
            $variant = 'secondary';
            $direction = 'flat';
        }

        $absValue = number_format(abs($number), $decimals);
        $prefix = $this->stringOpt('prefix');
        if ($prefix === '') {
            // 默认给正数补 '+'，负数保留 '-'（absValue 已取绝对值，需手工还原符号）
            $prefix = $number > 0 ? '+' : ($number < 0 ? '-' : '');
        }
        $suffix = $this->stringOpt('suffix');

        $icon = match ($direction) {
            'up' => 'ti ti-trending-up',
            'down' => 'ti ti-trending-down',
            default => 'ti ti-minus',
        };

        $class = Html::cls(
            'badge rounded-pill',
            $this->get('soft') ? "bg-{$variant}-subtle text-{$variant}" : "text-bg-{$variant}"
        );
        $html = '<span'.$this->attrs(['class' => $class]).'>'
            .'<i class="'.$icon.' me-1"></i>'
            .$this->escape($prefix.$absValue.$suffix)
            .'</span>';

        $label = $this->stringOpt('label');
        if ($label !== '') {
            $html .= ' <span class="text-muted small ms-1">'.$this->escape($label).'</span>';
        }

        return $html;
    }
}
