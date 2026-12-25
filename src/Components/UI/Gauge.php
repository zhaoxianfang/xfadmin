<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\UI;

use zxf\XfAdmin\Components\Component;
use zxf\XfAdmin\Support\Html;

/**
 * 半环仪表盘（SVG 绘制，零 JS 零插件，用于「达成率 / 健康度 / 评分」等单一指标）
 *
 * 与 ProgressRing 的区别：ProgressRing 是整圆环（适合表格/卡片里的小指标），
 * Gauge 是半圆弧（带刻度与量程标签），视觉上更像仪表，适合仪表板首屏。
 *
 * XfAdmin::gauge([
 *     'value'     => 72,               // 当前值
 *     'min'       => 0,                // 量程下限
 *     'max'       => 100,              // 量程上限
 *     'unit'      => '%',              // 数值后缀
 *     'label'     => '本月目标达成',     // 弧下方的说明文字
 *     'variant'   => 'success',        // 进度弧颜色（primary/success/warning/danger/info…）
 *     'size'      => 220,              // 图形宽度（像素）
 *     'thickness' => 14,               // 弧线粗细（像素）
 *     'decimals'  => 0,                // 数值小数位
 * ])
 *
 * 实现要点（无 JS 的 SVG 进度弧）：
 *   半圆弧用 <path A> 画一段，路径总长 = π × 半径；
 *   进度弧靠 stroke-dasharray 截取前 N 段（第二段给足长度，避免虚线段重复出现）。
 */
class Gauge extends Component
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
            'min' => 0,
            'max' => 100,
            'unit' => '',
            'label' => '',
            'variant' => 'primary',
            'size' => 220,
            'thickness' => 14,
            'decimals' => 0,
            'show_range' => true,   // 是否显示量程两端数字
        ];
    }

    /**
     * html（protected实例方法）
     *
     * @return string result
     */
    protected function html(): string
    {
        // 尺寸夹紧：过小会导致弧线与文字重叠，过大在小容器里会溢出
        $size = max(120, min(640, $this->intOpt('size', 220)));
        $thickness = max(4, min(40, $this->intOpt('thickness', 14)));
        $decimals = max(0, min(4, $this->intOpt('decimals', 0)));

        $min = $this->floatOpt('min', 0.0);
        $max = $this->floatOpt('max', 100.0);
        // 量程非法（max <= min）时退化为 0~100，避免除零得到 NAN 宽度
        if ($max <= $min) {
            $min = 0.0;
            $max = 100.0;
        }
        $value = $this->floatOpt('value', 0.0);
        $ratio = ($value - $min) / ($max - $min);
        $ratio = max(0.0, min(1.0, $ratio));

        // 半径与圆心：留出描边宽度的一半，防止弧线被 SVG 视口裁掉
        $radius = ($size / 2) - ($thickness / 2) - 1;
        $centerX = $size / 2;
        $centerY = $radius + ($thickness / 2) + 1;
        $arcLength = M_PI * $radius;

        $variant = $this->enum($this->get('variant'), self::ENUM_VARIANT, 'primary');
        $color = 'var(--bs-'.$variant.')';

        // 两端刻度文字与下方标签需要额外高度
        $bottomPad = $this->get('show_range') ? 24 : 10;
        $height = (int) ceil($centerY + $bottomPad);

        $groupAttr = [
            'class' => 'xf-gauge',
            'style' => 'width:'.$size.'px;max-width:100%',
            'role' => 'img',
            'aria-label' => trim(
                ($this->stringOpt('label') !== '' ? $this->stringOpt('label').'：' : '')
                .number_format($value, $decimals).$this->stringOpt('unit')
            ),
        ];

        $html = '<div'.$this->attrs($groupAttr).'>';
        $html .= '<svg viewBox="0 0 '.$size.' '.$height.'" width="100%" height="'.$height.'"'
            .' focusable="false" aria-hidden="true" preserveAspectRatio="xMidYMid meet">';

        // 轨道（底弧）：整段半圆
        $html .= '<path d="M '.$this->num($centerX - $radius).' '.$this->num($centerY)
            .' A '.$this->num($radius).' '.$this->num($radius).' 0 0 1 '
            .$this->num($centerX + $radius).' '.$this->num($centerY).'"'
            .' fill="none" stroke="var(--bs-border-color)" stroke-width="'.$thickness.'"'
            .' stroke-linecap="round" class="xf-gauge-track"/>';

        // 进度弧：dasharray = 「实线长度 空白长度」，空白给足整段弧长即可只画一段
        $fillLength = $arcLength * $ratio;
        if ($fillLength > 0.01) {
            $html .= '<path d="M '.$this->num($centerX - $radius).' '.$this->num($centerY)
                .' A '.$this->num($radius).' '.$this->num($radius).' 0 0 1 '
                .$this->num($centerX + $radius).' '.$this->num($centerY).'"'
                .' fill="none" stroke="'.$color.'" stroke-width="'.$thickness.'"'
                .' stroke-linecap="round" class="xf-gauge-fill"'
                .' stroke-dasharray="'.$this->num($fillLength).' '.$this->num($arcLength).'"/>';
        }

        // 中心数值：放在弧内偏上，避免与两端的量程数字碰撞
        $valueText = number_format($value, $decimals);
        $html .= '<text x="'.$this->num($centerX).'" y="'.$this->num($centerY - $thickness - 4).'"'
            .' text-anchor="middle" class="xf-gauge-value">'.$this->escape($valueText).'</text>';
        if ($this->stringOpt('unit') !== '') {
            $html .= '<text x="'.$this->num($centerX + ($size / 2) * 0.34).'" y="'.$this->num($centerY - $thickness - 6).'"'
                .' text-anchor="start" class="xf-gauge-unit">'.$this->escape($this->stringOpt('unit')).'</text>';
        }

        if ($this->get('show_range')) {
            $html .= '<text x="0" y="'.$this->num($centerY + 18).'" text-anchor="start" class="xf-gauge-range">'
                .$this->escape(number_format($min, $decimals)).'</text>';
            $html .= '<text x="'.$this->num($size).'" y="'.$this->num($centerY + 18).'" text-anchor="end" class="xf-gauge-range">'
                .$this->escape(number_format($max, $decimals)).'</text>';
        }

        $html .= '</svg>';

        if ($this->stringOpt('label') !== '') {
            $html .= '<div class="xf-gauge-label">'.$this->escape($this->stringOpt('label')).'</div>';
        }

        return $html.'</div>';
    }

    /**
     * 数字格式化：SVG 属性里需要定长小数、且不能出现科学计数法（1.0E-5 会让属性非法）
     *
     * @param  float  $value  原始数值
     * @return string 保留两位小数的字符串
     */
    private function num(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.') ?: '0';
    }
}
