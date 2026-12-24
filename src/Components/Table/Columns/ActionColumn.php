<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\Table\Columns;

use Closure;
use zxf\XfAdmin\Components\Table\Column;
use zxf\XfAdmin\Support\Html;
use zxf\XfAdmin\XfAdmin;

/**
 * 操作列（行内按钮组）
 *
 * ActionColumn::make('op')->label('操作')->actions([
 *     ['text' => '编辑', 'icon' => 'ti ti-edit', 'variant' => 'soft-primary', 'href' => '/admin/users/{id}/edit'],
 *     ['text' => '删除', 'icon' => 'ti ti-trash', 'variant' => 'soft-danger', 'url' => '/admin/users/{id}', 'method' => 'DELETE', 'confirm' => '确认删除？'],
 * ])
 *
 * 两种输出形态：
 *  - 静态表格：服务端渲染真实按钮（{字段} 占位按当前行替换），并带 data-xf-row-action 供 RowActions 接管；
 *  - 服务端表格（DataTable）：输出 xfRender=actions 配置，由 JS 按同一份 items 渲染，样式与静态表格一致。
 */
class ActionColumn extends Column
{
    protected function defaults(): array
    {
        return parent::defaults() + [
            'actions' => [],
            'sortable' => false,
            'searchable' => false,
            'class' => 'text-end',
            'cell_class' => 'text-end text-nowrap',
        ];
    }

    /**
     * 设置行操作按钮列表
     *
     * @param  array  $actions  每项支持：text/label、icon、variant、href、url、method、confirm、target、attrs
     */
    public function actions(array $actions): static
    {
        $this->options['actions'] = array_values($actions);

        return $this;
    }

    public function toArray(): array
    {
        $config = parent::toArray();
        $actions = (array) $this->options['actions'];

        // 服务端表格：由前端渲染器按 items 生成按钮（与静态渲染共用同一份配置）
        $config['actions'] = $actions;
        $config['raw'] = true;

        // 静态表格：服务端直接渲染按钮，占位符按当前行替换
        $config['format'] = static function (mixed $row) use ($actions): string {
            if ($actions === []) {
                return '';
            }
            $fieldMap = [];
            if (is_array($row)) {
                foreach ($row as $fieldKey => $fieldValue) {
                    if (is_scalar($fieldValue)) {
                        $fieldMap[(string) $fieldKey] = (string) $fieldValue;
                    }
                }
            } elseif (is_object($row)) {
                foreach (get_object_vars($row) as $fieldKey => $fieldValue) {
                    if (is_scalar($fieldValue)) {
                        $fieldMap[(string) $fieldKey] = (string) $fieldValue;
                    }
                }
            }

            $replace = static function (mixed $value) use ($fieldMap): string {
                if (! is_scalar($value)) {
                    return '';
                }

                return (string) preg_replace_callback('/\{([A-Za-z0-9_.]+)\}/', static function (array $match) use ($fieldMap): string {
                    return $fieldMap[$match[1]] ?? '';
                }, (string) $value);
            };

            $html = '';
            foreach ($actions as $action) {
                if (! is_array($action)) {
                    continue;
                }
                $text = (string) ($action['text'] ?? $action['label'] ?? '');
                $icon = isset($action['icon']) ? (string) $action['icon'] : '';
                $variant = (string) ($action['variant'] ?? 'primary');
                $href = isset($action['href']) ? $replace($action['href']) : null;
                $url = isset($action['url']) ? $replace($action['url']) : ($href ?? '');
                $method = strtoupper((string) ($action['method'] ?? 'GET'));
                $confirm = $replace($action['confirm'] ?? '');
                $target = isset($action['target']) ? (string) $action['target'] : null;

                $attrs = [];
                $attrs['class'] = 'btn btn-sm btn-'.$variant.' me-1';
                if ($icon !== '') {
                    $attrs['class'] .= '';
                }
                $label = ($icon !== '' ? '<i class="'.Html::escape($icon).' me-1"></i>' : '').Html::escape($text);

                if ($method === 'GET' && $href !== null) {
                    $attrs['href'] = $href;
                    if ($target !== null) {
                        $attrs['target'] = $target;
                        $attrs['rel'] = 'noopener noreferrer';
                    }
                    $html .= '<a'.Html::attrs($attrs).'>'.$label.'</a>';
                    continue;
                }
                // 非 GET：输出行操作声明按钮，交由 RowActions（data-xf-row-action）统一接管
                $attrs['type'] = 'button';
                $attrs['data-xf-row-action'] = '';
                $attrs['data-url'] = $url;
                $attrs['data-method'] = $method;
                if ($confirm !== '') {
                    $attrs['data-confirm'] = $confirm;
                }
                $attrs['data-label'] = $text;
                $html .= '<button'.Html::attrs($attrs).'>'.$label.'</button>';
            }

            return $html;
        };

        return $config;
    }
}
