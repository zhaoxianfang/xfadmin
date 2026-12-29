<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\Data;

use zxf\XfAdmin\Components\Component;
use zxf\XfAdmin\Support\Html;

/**
 * 活跃度热力图（按「周 × 星期」网格铺格子，颜色深浅表示数值大小）
 *
 * 常用于「近 12 周提交记录」「用户活跃日历」「接口每日调用量」等场景：
 * 纯 CSS grid 绘制，无任何 JS 依赖，hover 时用原生 title 显示明细。
 *
 * XfAdmin::heatmapGrid([
 *     'cells' => [
 *         ['label' => '2026-01-05', 'value' => 3],
 *         ['label' => '2026-01-06', 'value' => 0],
 *         // ……
 *     ],
 *     'columns'  => 7,          // 每行几格（按周展示就是 7）
 *     'max'      => null,       // 色阶上限；null 时取数据最大值
 *     'levels'   => 4,          // 色阶档数（0 = 无数据，1..4 由浅到深）
 *     'weekdays' => ['一','二','三','四','五','六','日'],  // 列标题（传 null 不显示）
 *     'row_labels' => null,     // 行标题（如 ['第1周','第2周']），长度可少于行数
 *     'legend'   => true,       // 是否显示右下角色阶图例
 *     'unit'     => '次',       // 图例与提示里的单位
 * ])
 */
class HeatmapGrid extends Component
{
    /**
     * defaults（protected实例方法）
     *
     * @return array result
     */
    protected function defaults(): array
    {
        return [
            'cells' => [],
            'columns' => 7,
            'max' => null,
            'levels' => 4,
            'weekdays' => ['一', '二', '三', '四', '五', '六', '日'],
            'row_labels' => null,
            'legend' => true,
            'unit' => '',
            'empty' => '暂无数据',
        ];
    }

    /**
     * html（protected实例方法）
     *
     * @return string result
     */
    protected function html(): string
    {
        $cells = $this->arrayOpt('cells');
        if ($cells === []) {
            return '<div'.$this->attrs(['class' => 'xf-heatmap is-empty']).'>'
                .'<span class="text-muted">'.$this->escape($this->stringOpt('empty', '暂无数据')).'</span></div>';
        }

        $columns = max(1, min(53, $this->intOpt('columns', 7)));
        $levels = max(1, min(6, $this->intOpt('levels', 4)));

        // 数值集合：用于自动确定色阶上限（显式 max 优先）
        $values = [];
        foreach ($cells as $cell) {
            if (is_array($cell) && is_numeric($cell['value'] ?? null)) {
                $values[] = (float) $cell['value'];
            }
        }
        $maxValue = is_numeric($this->get('max')) ? (float) $this->get('max') : max($values ?: [0.0]);
        if ($maxValue <= 0) {
            $maxValue = 1.0;
        }

        $weekdays = $this->arrayOpt('weekdays');
        $rowLabels = $this->arrayOpt('row_labels');
        $unit = $this->scalarOpt('unit');

        $html = '<div'.$this->attrs(['class' => Html::cls('xf-heatmap', ['has-row-label' => $rowLabels !== []])]).'>';

        // 列标题（星期）
        if ($weekdays !== []) {
            $html .= '<div class="xf-heatmap-head" style="--xf-heat-cols:'.$columns.'">';
            // 有行标题时右上角留出与行标题同宽的空位，保证网格与标题对齐
            if ($rowLabels !== []) {
                $html .= '<span class="xf-heatmap-corner"></span>';
            }
            foreach (array_slice($weekdays, 0, $columns) as $day) {
                $html .= '<span class="xf-heatmap-head-cell">'.$this->escape($day).'</span>';
            }
            $html .= '</div>';
        }

        // 网格主体：按 columns 分组，每组一行
        $html .= '<div class="xf-heatmap-body">';
        $index = 0;
        $total = count($cells);
        $rowIndex = 0;

        while ($index < $total) {
            $rowCells = array_slice($cells, $index, $columns);
            $html .= '<div class="xf-heatmap-row" style="--xf-heat-cols:'.$columns.'">';

            if ($rowLabels !== []) {
                $label = $rowLabels[$rowIndex] ?? '';
                $html .= '<span class="xf-heatmap-row-label">'.$this->escape($label).'</span>';
            }

            foreach ($rowCells as $cell) {
                $data = is_array($cell) ? $cell : ['value' => $cell];
                $value = is_numeric($data['value'] ?? null) ? (float) $data['value'] : 0.0;
                $label = $this->scalarText($data['label'] ?? '');
                $level = $this->level($value, $maxValue, $levels);

                $title = trim($label.($value > 0 ? '：'.$this->formatNumber($value).$unit : '：无'));
                $html .= '<span class="xf-heatmap-grid-cell is-level-'.$level.'"'
                    .' title="'.$this->escape($title).'"'
                    .' role="img" aria-label="'.$this->escape($title).'"></span>';
            }

            // 末行不足 columns 时补空格，避免最后一行被拉伸变形
            $missing = $columns - count($rowCells);
            for ($pad = 0; $pad < $missing; $pad++) {
                $html .= '<span class="xf-heatmap-grid-cell is-placeholder" aria-hidden="true"></span>';
            }

            $html .= '</div>';
            $index += $columns;
            $rowIndex++;
        }
        $html .= '</div>';

        // 图例：少 → 多
        if ($this->get('legend')) {
            $html .= '<div class="xf-heatmap-legend"><span class="xf-heatmap-legend-text">少</span>';
            for ($level = 0; $level <= $levels; $level++) {
                $html .= '<span class="xf-heatmap-grid-cell is-level-'.$level.'" aria-hidden="true"></span>';
            }
            $html .= '<span class="xf-heatmap-legend-text">多</span></div>';
        }

        return $html.'</div>';
    }

    /**
     * 把数值映射到 0..levels 的色阶：0 表示无数据（value <= 0）
     *
     * 用「向上取整」而不是四舍五入：数值只要大于 0 就一定落在至少 level-1，
     * 避免「有 1 次提交却显示成和 0 次一样的空白」。
     *
     * @param  float  $value  当前值
     * @param  float  $max  色阶上限
     * @param  int  $levels  色阶档数
     * @return int 0..levels
     */
    private function level(float $value, float $max, int $levels): int
    {
        if ($value <= 0) {
            return 0;
        }
        $ratio = $value / $max;

        return max(1, min($levels, (int) ceil($ratio * $levels)));
    }

    /**
     * 数值格式化：整数原样输出，小数保留一位
     *
     * @param  float  $value  数值
     * @return string 格式化结果
     */
    private function formatNumber(float $value): string
    {
        return fmod($value, 1.0) === 0.0 ? (string) (int) $value : number_format($value, 1, '.', '');
    }
}
