<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\Table\Columns;

use zxf\XfAdmin\Components\Table\Column;
use zxf\XfAdmin\Components\Table\Columns\Concerns\CellFormatting;
use zxf\XfAdmin\Support\Html;

/**
 * 标签列（把值渲染为一组徽章，支持数组 / 逗号分隔字符串）
 *
 *   TagsColumn::make('tags')                                  // 自动轮换配色
 *   TagsColumn::make('tags')->variants(['primary', 'info'])
 *   TagsColumn::make('tags')->variant('soft-secondary')->limit(3)
 *
 * 支持三种分隔符（, ， ; ； |），并按 limit 截断后以 "+N" 计数收尾，
 * 避免长标签串把行高撑开。
 */
class TagsColumn extends Column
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
            'variant' => null,     // 固定配色（variant 名，不带 bg- 前缀）
            'variants' => null,     // 轮换配色数组
            'limit' => 0,       // 最多展示项数（0 = 全部）
            'pill' => false,     // 圆角胶囊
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
            return $this->renderTags($row, $field);
        };

        return $config;
    }

    /**
     * 渲染标签组
     *
     * @param  mixed  $row  整行数据
     * @param  string  $field  字段名
     * @return string result
     */
    protected function renderTags(mixed $row, string $field): string
    {
        $limit = (int) $this->getOption('limit');
        $items = $this->toList(Column::valueOf($row, $field), $limit);
        $empty = (string) $this->getOption('empty');
        if ($items === []) {
            return '<span class="text-muted">'.Html::escape($empty).'</span>';
        }
        $palette = $this->getOption('variants');
        if (! is_array($palette) || $palette === []) {
            $palette = ['primary', 'success', 'info', 'warning', 'secondary'];
        }
        $fixed = $this->getOption('variant');
        $pillClass = $this->getOption('pill') ? ' rounded-pill' : '';
        $html = '';
        foreach ($items as $index => $item) {
            $variant = is_string($fixed) && $fixed !== ''
                ? $fixed
                : (string) $palette[$index % count($palette)];
            $html .= '<span class="badge bg-'.$this->safeVariant($variant).'-subtle text-'.$this->safeVariant($variant).$pillClass.' me-1">'
                .Html::escape($item).'</span>';
        }

        return $html;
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
