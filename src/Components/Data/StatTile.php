<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\Data;

use zxf\XfAdmin\Components\Component;
use zxf\XfAdmin\Support\Html;
use zxf\XfAdmin\XfAdmin;

/**
 * 迷你统计块（图标 + 数值 + 标签，紧凑型指标展示）
 *
 * 与 StatCard / MetricCard 的区别：StatCard 是完整卡片（含趋势/迷你图/边框），
 * StatTile 是轻量紧凑块（适合侧栏、弹窗、抽屉、表格顶部的「小指标」区域）。
 *
 * XfAdmin::statTile([
 *     'label'  => '待处理订单',
 *     'value'  => 128,
 *     'icon'   => 'ti ti-clock',
 *     'variant'=> 'warning',    // primary|success|warning|danger|info|secondary
 *     'trend'  => 8.5,          // 可选变化率（%），显示趋势徽标
 *     'url'    => '/admin/orders?status=pending',   // 可选点击跳转
 * ])
 */
class StatTile extends Component
{
    /**
     * defaults（protected实例方法）
     *
     * @return array result
     */
    protected function defaults(): array
    {
        return [
            'label' => '',
            'value' => '',
            'icon' => null,
            'variant' => 'primary',
            'trend' => null,
            'url' => null,
            'hint' => null,
        ];
    }

    /**
     * html（protected实例方法）
     *
     * @return string result
     */
    protected function html(): string
    {
        $variant = $this->enum($this->get('variant'), self::ENUM_VARIANT, 'primary');
        $icon = $this->iconClass($this->get('icon'));

        $body = '';
        if ($icon !== '') {
            $body .= '<span class="avatar-sm rounded-circle bg-'.$variant.'-subtle text-'.$variant
                .' d-inline-flex align-items-center justify-content-center flex-shrink-0">'
                .'<i class="'.$this->escape($icon).'"></i></span>';
        }
        $valueHtml = $this->escape($this->scalarOpt('value'));
        $labelHtml = $this->escape($this->stringOpt('label'));

        $body .= '<div class="min-w-0">'
            .'<div class="fw-bold fs-5 lh-1">'.$valueHtml.'</div>'
            .'<div class="text-muted small text-truncate">'.$labelHtml.'</div>'
            .'</div>';

        $trend = '';
        if (is_numeric($this->get('trend'))) {
            $trend = (string) XfAdmin::trendBadge([
                'value' => (float) $this->get('trend'),
            ]);
        }

        $hint = $this->stringOpt('hint');
        $hintHtml = $hint !== '' ? '<div class="text-muted small mt-1">'.$this->escape($hint).'</div>' : '';

        $inner = '<div class="d-flex align-items-center gap-3">'.$body
            .($trend !== '' ? '<div class="ms-auto">'.$trend.'</div>' : '')
            .'</div>'.$hintHtml;

        $url = $this->stringOpt('url');
        if ($url !== '') {
            $inner = '<a href="'.$this->escape($this->safeUrl($url)).'" class="text-reset text-decoration-none">'.$inner.'</a>';
        }

        return '<div'.$this->attrs(['class' => Html::cls('xf-stat-tile border rounded p-3')]).'>'.$inner.'</div>';
    }
}
