<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\UI;

use zxf\XfAdmin\Components\Component;

/**
 * 环形进度（SVG 整圆，零 JS，常用于「配额 / 完成度 / 评分」等需要塞进小卡片的位置）
 *
 * 与 Progress（横条）的区别：环形占用正方形空间，可在圆心直接显示百分比，
 * 在表格单元格、卡头角落等窄位置比横条更省地方；与 Gauge 的区别见 Gauge 注释。
 *
 * XfAdmin::progressRing([
 *     'value'     => 64,            // 当前值（按 0~100 百分比理解，>100 自动夹紧）
 *     'label'     => '存储用量',     // 圆心下方小字（不传则只显示百分比）
 *     'caption'   => '64 / 100 GB', // 圆心下方第二行（可选）
 *     'variant'   => 'info',
 *     'size'      => 96,            // 直径（像素）
 *     'thickness' => 8,             // 圆环粗细（像素）
 *     'show_value' => true,         // 圆心是否显示百分比数字
 *     'decimals'  => 0,
 * ])
 */
class ProgressRing extends Component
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
            'label' => '',
            'caption' => '',
            'variant' => 'primary',
            'size' => 96,
            'thickness' => 8,
            'show_value' => true,
            'decimals' => 0,
            'unit' => '%',   // 圆心数字后缀（传 '' 可只显示裸数字）
        ];
    }

    /**
     * html（protected实例方法）
     *
     * @return string result
     */
    protected function html(): string
    {
        $size = max(48, min(480, $this->intOpt('size', 96)));
        $thickness = max(3, min(48, $this->intOpt('thickness', 8)));
        $decimals = max(0, min(4, $this->intOpt('decimals', 0)));

        $value = $this->floatOpt('value', 0.0);
        $ratio = max(0.0, min(1.0, $value / 100));

        $radius = ($size / 2) - ($thickness / 2) - 1;
        $center = $size / 2;
        $circumference = 2 * M_PI * $radius;

        $variant = $this->enum($this->get('variant'), self::ENUM_VARIANT, 'primary');
        $color = 'var(--bs-'.$variant.')';

        $valueText = number_format($value, $decimals);
        $unit = $this->scalarOpt('unit', '%');
        $aria = trim(($this->stringOpt('label') !== '' ? $this->stringOpt('label').'：' : '')
            .$valueText.$unit);

        $html = '<div'.$this->attrs([
            'class' => 'xf-ring',
            'style' => 'width:'.$size.'px;max-width:100%;--xf-ring-size:'.$size.'px',
            'role' => 'img',
            'aria-label' => $aria,
        ]).'>';

        $html .= '<svg viewBox="0 0 '.$size.' '.$size.'" width="100%" height="'.$size.'"'
            .' focusable="false" aria-hidden="true">';
        // 轨道圆
        $html .= '<circle cx="'.$this->num($center).'" cy="'.$this->num($center).'" r="'.$this->num($radius).'"'
            .' fill="none" stroke="var(--bs-border-color)" stroke-width="'.$thickness.'" class="xf-ring-track"/>';
        // 进度圆：dasharray = 实线长 + 剩余空白长，天然不重复
        $html .= '<circle cx="'.$this->num($center).'" cy="'.$this->num($center).'" r="'.$this->num($radius).'"'
            .' fill="none" stroke="'.$color.'" stroke-width="'.$thickness.'"'
            .' stroke-linecap="round" class="xf-ring-fill"'
            .' transform="rotate(-90 '.$this->num($center).' '.$this->num($center).')"'
            .' stroke-dasharray="'.$this->num($circumference * $ratio).' '.$this->num($circumference).'"/>';
        $html .= '</svg>';

        // 圆心文字：百分比 + 说明 + 副标题（无内容时不输出空标签）
        if ($this->get('show_value') || $this->stringOpt('label') !== '' || $this->stringOpt('caption') !== '') {
            $html .= '<div class="xf-ring-center">';
            if ($this->get('show_value')) {
                $html .= '<span class="xf-ring-value">'.$this->escape($valueText)
                    .($unit !== '' ? '<small>'.$this->escape($unit).'</small>' : '').'</span>';
            }
            if ($this->stringOpt('label') !== '') {
                $html .= '<span class="xf-ring-label">'.$this->escape($this->stringOpt('label')).'</span>';
            }
            if ($this->stringOpt('caption') !== '') {
                $html .= '<span class="xf-ring-caption">'.$this->escape($this->stringOpt('caption')).'</span>';
            }
            $html .= '</div>';
        }

        return $html.'</div>';
    }

    /**
     * 数字格式化：保留两位小数后去掉末尾 0，保证 SVG 属性是合法定长小数
     *
     * @param  float  $value  原始数值
     * @return string 格式化结果
     */
    private function num(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.') ?: '0';
    }
}
