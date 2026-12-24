<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\Table\Columns;

use zxf\XfAdmin\Components\Table\Column;
use zxf\XfAdmin\Components\Table\Columns\Concerns\CellFormatting;
use zxf\XfAdmin\Support\Html;

/**
 * 进度条列（把数值渲染为横向进度条，可带数值标签）
 *
 *   ProgressColumn::make('progress')                          // 0-100，自动配色
 *   ProgressColumn::make('used')->max(1024)->suffix('MB')
 *   ProgressColumn::make('rate')->variant('success')->height(6)->showValue(false)
 *
 * 自动配色规则与大屏仪表盘一致：<60 success、<85 warning、其余 danger，
 * 便于「容量/健康度」类指标一眼辨识（配色经白名单校验，可被显式 variant 覆盖）。
 */
class ProgressColumn extends Column
{
    use CellFormatting;

    /**
     * 列默认配置
     *
     * @return array result
     */
    protected function defaults(): array
    {
        return parent::defaults() + [
            'max' => 100,      // 满值
            'variant' => null,     // 固定配色；null = 按百分比自动配色
            'striped' => false,
            'show_value' => true,     // 是否显示右侧数值
            'decimals' => 0,
            'suffix' => '',       // 数值后缀（% / MB / 单）
            'height' => null,     // 进度条高度（px）
            'empty' => '-',
        ];
    }

    /**
     * 输出列配置
     *
     * @return array<string,mixed>
     */
    public function toArray(): array
    {
        $config = parent::toArray();
        $field = $this->name;
        $config['cell'] = function (mixed $row) use ($field): string {
            return $this->renderProgress($row, $field);
        };

        return $config;
    }

    /**
     * 渲染进度条
     *
     * @param  mixed  $row  整行数据
     * @param  string  $field  字段名
     * @return string result
     */
    protected function renderProgress(mixed $row, string $field): string
    {
        $value = Column::valueOf($row, $field);
        if (! is_numeric($value)) {
            return '<span class="text-muted">'.Html::escape((string) $this->getOption('empty')).'</span>';
        }
        $max = (float) $this->getOption('max');
        if ($max <= 0) {
            $max = 100.0;
        }
        $current = (float) $value;
        $percent = max(0.0, min(100.0, $current / $max * 100));
        $variant = $this->getOption('variant');
        if (! is_string($variant) || $variant === '') {
            $variant = $percent < 60 ? 'success' : ($percent < 85 ? 'warning' : 'danger');
        }
        $variant = $this->safeVariant($variant);
        $decimals = max(0, (int) $this->getOption('decimals'));
        $label = number_format($current, $decimals).(string) $this->getOption('suffix');
        $height = $this->getOption('height');
        $barStyle = is_numeric($height) && (float) $height > 0
            ? ' style="height:'.(float) $height.'px"'
            : '';
        $striped = $this->getOption('striped') ? ' progress-bar-striped' : '';
        $bar = '<div class="progress xf-cell-progress" role="progressbar" aria-valuenow="'.(int) round($percent)
            .'" aria-valuemin="0" aria-valuemax="100"'.$barStyle.'>'
            .'<div class="progress-bar bg-'.$variant.$striped.'" style="width:'.round($percent, 2).'%"></div></div>';
        $valueHtml = $this->getOption('show_value')
            ? '<span class="small text-muted ms-2 text-nowrap">'.Html::escape($label).'</span>'
            : '';

        return '<div class="d-flex align-items-center xf-cell-progress-wrap">'.$bar.$valueHtml.'</div>';
    }

    /**
     * 配色名白名单化（防 class 逃逸）
     *
     * @param  string  $variant  配色名
     * @return string 合法配色名（非法值回退 secondary）
     */
    protected function safeVariant(string $variant): string
    {
        $allowed = ['primary', 'secondary', 'success', 'danger', 'warning', 'info', 'light', 'dark'];

        return in_array($variant, $allowed, true) ? $variant : 'secondary';
    }
}
