<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\Table\Columns;

use Closure;
use zxf\XfAdmin\Components\Table\Column;
use zxf\XfAdmin\Support\Html;

/**
 * 开关/布尔列
 *
 * ToggleColumn::make('enabled')->label('启用')->url('/admin/users/{id}/toggle')
 * BoolColumn 语义：静态表格输出只读状态胶囊；DataTable 输出可交互 switch（render=switch）
 *
 * 说明：url 支持 {字段} 占位（与前端 xfRender.switch 的 url 占位规则一致），
 * 静态渲染时按当前行替换，服务端表格由 JS 替换。
 */
class ToggleColumn extends Column
{
    protected function defaults(): array
    {
        return parent::defaults() + [
            'url' => null,       // 切换地址（支持 {id} 等行字段占位）
            'on_label' => '启用',
            'off_label' => '停用',
            'on_color' => 'success',
            'off_color' => 'secondary',
            'searchable' => false,
            'sortable' => false,
        ];
    }

    /** 切换地址（支持 {字段} 占位） */
    public function url(string $url): static
    {
        $this->options['url'] = $url;
        $this->options['render'] = ['type' => 'switch', 'url' => $url];

        return $this;
    }

    public function toArray(): array
    {
        $config = parent::toArray();

        $field = $this->getName();
        $userFormat = $this->options['format'];
        $onLabel = (string) $this->options['on_label'];
        $offLabel = (string) $this->options['off_label'];
        $onColor = $this->allowColor($this->options['on_color'], 'success');
        $offColor = $this->allowColor($this->options['off_color'], 'secondary');
        $url = is_string($this->options['url']) ? $this->options['url'] : null;

        $config['format'] = static function (mixed $row) use ($field, $userFormat, $onLabel, $offLabel, $onColor, $offColor, $url): string {
            $value = is_array($row) ? Html::get($row, $field) : (is_object($row) ? ($row->{$field} ?? null) : null);
            if ($userFormat instanceof Closure) {
                $value = $userFormat($value, $row);
            }
            $on = in_array($value, [1, '1', true, 'true', 'on', 'yes'], true);
            $label = $on ? $onLabel : $offLabel;
            $color = $on ? $onColor : $offColor;
            $html = '<span class="badge text-bg-'.$color.'">'.Html::escape($label).'</span>';

            // 有切换地址时：静态表格降级为「带确认的行操作按钮」，服务端表格由 JS 渲染 switch
            if ($url === null) {
                return $html;
            }
            $resolved = $url;
            if (is_array($row)) {
                $resolved = preg_replace_callback('/\{([A-Za-z0-9_.]+)\}/', static function (array $m) use ($row): string {
                    $found = Html::get($row, $m[1]);

                    return is_scalar($found) ? rawurlencode((string) $found) : '';
                }, $url);
            }

            return $html.' <a href="'.Html::escape((string) $resolved).'" class="xf-row-toggle small ms-1" data-xf-row-action data-url="'
                .Html::escape((string) $resolved).'" data-confirm="确认切换状态？" aria-label="切换状态">切换</a>';
        };
        $config['raw'] = true;

        return $config;
    }

    private function allowColor(mixed $color, string $default): string
    {
        return in_array($color, ['primary', 'secondary', 'success', 'danger', 'warning', 'info', 'light', 'dark'], true)
            ? (string) $color
            : $default;
    }
}
