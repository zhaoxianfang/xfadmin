<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\Table\Columns;

use Closure;
use zxf\XfAdmin\Components\Table\Column;
use zxf\XfAdmin\Support\Html;

/**
 * 徽章列（值 → 语义色），对标 Filament 的 BadgeColumn
 *
 * BadgeColumn::make('status')->label('状态')->colors([
 *     '1' => 'success', '0' => 'danger', '2' => 'warning',
 * ])->labels(['1' => '启用', '0' => '禁用'])
 *
 * 说明：同时产出两套能力，保证静态表格与 DataTable 表现一致
 *  - format：服务端渲染 <span class="badge text-bg-X">标签</span>（静态 Table 直接可见）
 *  - render：DataTable 前端渲染器 'status'（服务端表格由 JS 渲染，样式同源）
 */
class BadgeColumn extends Column
{
    protected function defaults(): array
    {
        return parent::defaults() + [
            'labels' => [],        // 值 => 显示文案
            'default_color' => 'secondary', // 未命中映射时的颜色
            'pill' => false,       // 胶囊圆角
            'dot' => false,        // 前置圆点（状态指示）
        ];
    }

    /**
     * 设置值 → 颜色映射
     *
     * @param  array  $colors  如 ['1' => 'success', '0' => 'danger']
     */
    public function colors(array $colors): static
    {
        $this->options['badges'] = $colors;

        return $this;
    }

    /**
     * 设置值 → 显示文案映射
     *
     * @param  array  $labels  如 ['1' => '启用', '0' => '禁用']
     */
    public function labels(array $labels): static
    {
        $this->options['labels'] = $labels;

        return $this;
    }

    /** 胶囊样式（rounded-pill） */
    public function pill(bool $pill = true): static
    {
        $this->options['pill'] = $pill;

        return $this;
    }

    /** 前置状态圆点 */
    public function dot(bool $dot = true): static
    {
        $this->options['dot'] = $dot;

        return $this;
    }

    public function toArray(): array
    {
        $config = parent::toArray();

        $field = $this->getName();
        $userFormat = $this->options['format'];
        // 颜色映射复用 badges（父类已写入 config['badges']，前端渲染器同源）
        $colors = (array) ($this->options['badges'] ?? []);
        $labels = (array) ($this->options['labels'] ?? []);
        $defaultColor = $this->allowedColor($this->options['default_color'], 'secondary');
        $pill = (bool) $this->options['pill'];
        $dot = (bool) $this->options['dot'];

        $config['format'] = static function (mixed $row) use ($field, $userFormat, $colors, $labels, $defaultColor, $pill, $dot): string {
            $value = is_array($row) ? Html::get($row, $field) : (is_object($row) ? ($row->{$field} ?? null) : null);
            if ($userFormat instanceof Closure) {
                $value = $userFormat($value, $row);
            }
            if ($value === null || $value === '') {
                return '<span class="text-muted">-</span>';
            }
            $key = is_bool($value) ? ($value ? '1' : '0') : (string) $value;
            $color = BadgeColumn::allowedColor($colors[$key] ?? $colors[$value] ?? null, $defaultColor);
            $text = $labels[$key] ?? $labels[$value] ?? $key;
            $class = Html::cls('badge', 'text-bg-'.$color, ['rounded-pill' => $pill]);
            $prefix = $dot ? '<span class="xf-badge-dot bg-'.$color.'"></span>' : '';

            return '<span class="'.$class.'">'.$prefix.Html::escape($text).'</span>';
        };
        $config['raw'] = true;

        return $config;
    }

    /** 颜色白名单（避免任意 class 逃逸） */
    private static function allowedColor(mixed $color, string $default): string
    {
        $allowed = ['primary', 'secondary', 'success', 'danger', 'warning', 'info', 'light', 'dark'];
        $color = is_string($color) ? strtolower(trim($color)) : '';
        // 兼容 Bootstrap 5.3 的 subtle 变体（text-bg-* 同样支持）
        if (str_starts_with($color, 'subtle-')) {
            $base = substr($color, strlen('subtle-'));
            $color = in_array($base, $allowed, true) ? $color : $default;

            return $color;
        }

        return in_array($color, $allowed, true) ? $color : $default;
    }
}
