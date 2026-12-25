<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\UI;

use zxf\XfAdmin\Components\Component;
use zxf\XfAdmin\Support\Html;

/**
 * 达成率进度条（带「目标刻度线」，支持超 100% 溢出提示）
 *
 * 与 Progress 的区别：Progress 只表达「完成多少」，Meter 额外表达「目标在哪」——
 * 进度条上有一根竖线标出目标位置，当前值超过目标时条体变成功色并提示超出量。
 *
 * XfAdmin::meter([
 *     'value'   => 1240,           // 当前值
 *     'max'     => 2000,           // 量程上限（条体满格对应 max）
 *     'target'  => 1000,           // 目标值（在条体上画刻度线；null 不画）
 *     'label'   => '本月销售额',    // 左侧标题
 *     'unit'    => '件',           // 数值单位
 *     'variant' => 'primary',      // 未达标时颜色
 *     'over_variant' => 'success', // 超过目标时颜色
 *     'show_percent' => true,      // 是否显示百分比
 *     'striped' => false,          // 条纹动画（长时间任务用）
 *     'height'  => null,           // 条体高度（CSS 长度，如 '10px'）
 * ])
 */
class Meter extends Component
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
            'max' => 100,
            'target' => null,
            'label' => '',
            'unit' => '',
            'variant' => 'primary',
            'over_variant' => 'success',
            'show_percent' => true,
            'striped' => false,
            'height' => null,
            // 数值格式
            'decimals' => 0,
            'thousand_sep' => true,
        ];
    }

    /**
     * html（protected实例方法）
     *
     * @return string result
     */
    protected function html(): string
    {
        $max = $this->floatOpt('max', 100.0);
        // 量程为 0/负数时按 100 处理，避免除零得到 NAN 或 INF 宽度
        if ($max <= 0) {
            $max = 100.0;
        }
        $value = $this->floatOpt('value', 0.0);
        $percent = ($value / $max) * 100;
        // 条体宽度夹紧 0~100：超出量程时靠「超出提示」文字表达，而不是把条体撑破容器
        $barWidth = max(0.0, min(100.0, $percent));

        $target = $this->get('target');
        $targetPercent = null;
        if (is_numeric($target)) {
            $targetPercent = max(0.0, min(100.0, ((float) $target / $max) * 100));
        }
        $isOver = $targetPercent !== null && $percent > $targetPercent && $targetPercent < 100;

        $variant = $this->enum($this->get('variant'), self::ENUM_VARIANT, 'primary');
        $overVariant = $this->enum($this->get('over_variant'), self::ENUM_VARIANT, 'success');
        $fillVariant = $isOver ? $overVariant : $variant;

        $decimals = max(0, min(4, $this->intOpt('decimals', 0)));
        $format = fn (float $number): string => number_format(
            $number,
            $decimals,
            '.',
            $this->get('thousand_sep') ? ',' : ''
        );

        $height = $this->cssLen($this->get('height'));
        $unit = $this->scalarOpt('unit');

        $html = '<div'.$this->attrs(['class' => 'xf-meter']).'>';

        // 头部：标题 + 当前值 / 量程（+ 百分比）
        if ($this->stringOpt('label') !== '' || $this->get('show_percent')) {
            $html .= '<div class="xf-meter-head">';
            $html .= '<span class="xf-meter-label">'.$this->escape($this->stringOpt('label')).'</span>';
            $html .= '<span class="xf-meter-value">';
            $html .= $this->escape($format($value).$unit);
            $html .= '<span class="xf-meter-max"> / '.$this->escape($format($max).$unit).'</span>';
            if ($this->get('show_percent')) {
                $html .= '<span class="xf-meter-percent">'.number_format($percent, 0).'%</span>';
            }
            $html .= '</span></div>';
        }

        // 条体
        $trackStyle = $height !== '' ? ' style="height:'.$height.'"' : '';
        $trackClass = Html::cls('xf-meter-track', $this->get('striped') ? 'is-striped' : '');
        $html .= '<div class="'.$this->escape($trackClass).'"'.$trackStyle.' role="progressbar"'
            .' aria-valuenow="'.$this->escape((string) round($percent)).'"'
            .' aria-valuemin="0" aria-valuemax="100"'
            .' aria-label="'.($this->stringOpt('label') !== '' ? $this->escape($this->stringOpt('label')) : '达成率').'">';
        $html .= '<span class="xf-meter-fill bg-'.$fillVariant.'" style="width:'.$this->num($barWidth).'%"></span>';

        // 目标刻度：竖线 + 三角标，位置与条体同坐标系
        if ($targetPercent !== null) {
            $html .= '<span class="xf-meter-target" style="left:'.$this->num($targetPercent).'%"'
                .' title="目标：'.$this->escape($format((float) $target).$unit).'"></span>';
        }
        $html .= '</div>';

        // 脚注：目标值 / 超出量
        $foot = [];
        if ($targetPercent !== null) {
            $foot[] = '<span class="xf-meter-foot-item">目标 '.$this->escape($format((float) $target).$unit).'</span>';
        }
        if ($isOver) {
            $foot[] = '<span class="xf-meter-foot-item text-'.$overVariant.'">'
                .'超出目标 '.$this->escape($format($value - (float) $target).$unit).'</span>';
        }
        if ($foot !== []) {
            $html .= '<div class="xf-meter-foot">'.implode('', $foot).'</div>';
        }

        return $html.'</div>';
    }

    /**
     * 数字格式化（SVG/百分比属性用）：定长小数并去掉末尾 0
     *
     * @param  float  $value  原始数值
     * @return string 格式化结果
     */
    private function num(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.') ?: '0';
    }
}
