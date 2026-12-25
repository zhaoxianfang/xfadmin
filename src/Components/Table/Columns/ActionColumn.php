<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\Table\Columns;

use Closure;
use zxf\XfAdmin\Components\Actions\Action;
use zxf\XfAdmin\Components\Table\Column;
use zxf\XfAdmin\Support\Html;

/**
 * 操作列（行内按钮组）
 *
 * ActionColumn::make('op')->label('操作')->actions([
 *     ['text' => '编辑', 'icon' => 'ti ti-edit', 'variant' => 'soft-primary', 'href' => '/admin/users/{id}/edit'],
 *     ['text' => '删除', 'icon' => 'ti ti-trash', 'variant' => 'soft-danger', 'url' => '/admin/users/{id}', 'method' => 'DELETE', 'confirm' => '确认删除？', 'can' => $canDelete],
 * ])
 *
 * 按权限显示操作按钮（三种写法等价，均支持 bool 或闭包惰性求值）：
 *  - 数组项 `can` / `authorize` / `visible` 任一为 false 时不渲染该按钮；
 *  - 直接传 Action 实例并 ->authorize(fn () => $can)；
 *  - 静态表格与 DataTable 共用同一判定，服务端不通过的按钮不会下发到前端（不泄露权限信息）。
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
     * @param  array  $actions  每项支持：text/label、icon、variant、href、url、method、confirm、target、attrs、
     *                          can/authorize/visible（权限判定），或直接传 Action 实例
     */
    public function actions(array $actions): static
    {
        $this->options['actions'] = array_values($actions);

        return $this;
    }

    /**
     * 过滤出「当前请求允许显示」的动作，并归一化为纯数组
     *
     * 两步合一：权限过滤 + 归一化。归一化后不含 Closure/can/authorize 等键，
     * 因此可安全 json_encode 给 DataTable（否则闭包无法序列化，会导致整表配置失效）。
     *
     * @return array<int, array<string, mixed>>
     */
    protected function visibleActions(): array
    {
        $items = [];
        foreach (array_values((array) $this->options['actions']) as $action) {
            // 形态一：Action 对象（权限、确认、方法等语义已在对象内部收敛）
            if ($action instanceof Action) {
                if (! $action->shouldRender()) {
                    continue;
                }
                $normalized = $action->jsonSerialize();
                // jsonSerialize 产出前端键名（label/icon/class/url/ajax/method），
                // 这里补回静态渲染需要的 variant 等原始信息，统一走单一路径
                $normalized['_href'] = $action->get('href');
                $normalized['_method'] = strtoupper((string) ($action->get('method') ?? 'GET'));
                $normalized['_variant'] = (string) ($action->get('variant') ?? 'primary');
                $normalized['_target'] = $action->get('target');
                $normalized['_confirm'] = (string) ($action->get('confirm') ?? '');
                $items[] = $normalized;
                continue;
            }
            if (! is_array($action)) {
                continue;
            }
            // 形态二：数组项（首步做权限判定，任一不通过即整体跳过）
            foreach (['can', 'authorize', 'visible'] as $gateKey) {
                if (array_key_exists($gateKey, $action) && ! Action::passes($action[$gateKey])) {
                    continue 2;
                }
            }
            // 剔除判定键，保证产物可序列化（前端无需也不应感知权限闭包）
            unset($action['can'], $action['authorize'], $action['visible']);
            $items[] = $action;
        }

        return $items;
    }

    /**
     * 供前端渲染器消费的动作项（剔除下划线前缀的内部键）
     *
     * visibleActions() 的产物同时服务两个用途：静态渲染需要 `_href`/`_method`/`_variant`
     * 等原始信息还原按钮，前端渲染器则只认 `url`/`ajax`/`method`/`class` 这些标准键。
     * 此处剥离内部键，避免把服务端实现细节塞进 data-xf-config JSON。
     *
     * @return array<int, array<string, mixed>>
     */
    protected function clientActions(): array
    {
        $items = [];
        foreach ($this->visibleActions() as $action) {
            $clean = [];
            foreach ($action as $key => $value) {
                if (is_string($key) && str_starts_with($key, '_')) {
                    continue;
                }
                if ($value === null || $value === '' || $value === []) {
                    continue;
                }
                $clean[$key] = $value;
            }
            $items[] = $clean;
        }

        return $items;
    }

    public function toArray(): array
    {
        $config = parent::toArray();
        $actions = $this->visibleActions();

        // 服务端表格：由前端渲染器按 items 生成按钮（与静态渲染共用同一份权限判定结果）
        $config['actions'] = $this->clientActions();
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

            $buttons = [];
            foreach ($actions as $action) {
                // 统一取值：数组项用 text/label/href，Action 对象走 _href/_variant 等归一键
                $text = (string) ($action['text'] ?? $action['label'] ?? '');
                $icon = isset($action['icon']) ? (string) $action['icon'] : '';
                $variant = (string) ($action['variant'] ?? $action['_variant'] ?? 'primary');
                $rawHref = $action['_href'] ?? ($action['href'] ?? null);
                $href = is_scalar($rawHref) ? $replace($rawHref) : null;
                $rawUrl = $action['_href'] ?? ($action['url'] ?? $href ?? '');
                $url = is_scalar($rawUrl) ? $replace($rawUrl) : '';
                $method = strtoupper((string) ($action['_method'] ?? $action['method'] ?? 'GET'));
                $confirm = $replace($action['_confirm'] ?? ($action['confirm'] ?? ''));
                $rawTarget = $action['_target'] ?? ($action['target'] ?? null);
                $target = is_scalar($rawTarget) ? (string) $rawTarget : null;

                $attrs = ['class' => 'btn btn-sm btn-'.$variant];
                $label = ($icon !== '' ? '<i class="'.Html::escape($icon).' me-1"></i>' : '').Html::escape($text);

                if ($method === 'GET' && $href !== null && $href !== '') {
                    $attrs['href'] = $href;
                    if ($target !== null && $target !== '') {
                        $attrs['target'] = $target;
                        $attrs['rel'] = 'noopener noreferrer';
                    }
                    $buttons[] = '<a'.Html::attrs($attrs).'>'.$label.'</a>';
                    continue;
                }
                if ($url === '') {
                    // 既无跳转地址又无 AJAX 目标：不输出无效按钮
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
                $buttons[] = '<button'.Html::attrs($attrs).'>'.$label.'</button>';
            }

            if ($buttons === []) {
                return '';
            }

            // 用 gap 容器替代逐按钮 me-1，避免最后一个按钮多出右侧外边距导致列宽偏移
            return '<div class="d-inline-flex flex-wrap gap-1 justify-content-end">'.implode('', $buttons).'</div>';
        };

        return $config;
    }
}
