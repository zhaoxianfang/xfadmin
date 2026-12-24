<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\UI;

use zxf\XfAdmin\Components\Component;
use zxf\XfAdmin\Components\Concerns\HasSchema;
use zxf\XfAdmin\Support\Html;

/**
 * 树形视图（对标 Filament Tree / Backpack TreeView）
 *
 * 适用于部门树、分类树、权限树与文件目录。支持任意层级嵌套、展开/折叠、
 * 节点链接、节点图标、禁用态、表单复选框（含父子级联）与完整 ARIA 树语义。
 *
 * XfAdmin::treeList([
 *     'items' => [
 *         ['id' => 1, 'label' => '总部', 'icon' => 'ti ti-building', 'children' => [
 *             ['id' => 2, 'label' => '研发部', 'url' => '/dept/2'],
 *         ]],
 *     ],
 *     'name' => 'dept_ids[]',  // 传 name 即开启复选框模式，value 指定默认选中 id
 *     'value' => [2],
 * ])
 */
class TreeList extends Component
{
    use HasSchema;

    /**
     * defaults（protected实例方法）
     *
     * @return array result
     */
    protected function defaults(): array
    {
        return [
            'items' => [],           // 节点数组，支持 children 无限嵌套
            'name' => null,          // 复选框字段名（如 dept_ids[]）；null=纯展示树
            'value' => [],           // 默认选中的节点 id 列表
            'expand_all' => false,   // 默认展开全部节点
            'aria_label' => '树形列表',
            'empty_text' => '暂无数据',
            'class' => null,
        ];
    }

    /**
     * html（protected实例方法）
     *
     * @return string result
     */
    protected function html(): string
    {
        $items = is_array($this->get('items')) ? $this->get('items') : [];
        if ($items === []) {
            return '<div class="xf-tree-empty text-muted small py-3">'.$this->text($this->get('empty_text')).'</div>';
        }

        $selected = $this->normalizeSelected($this->get('value'));
        $name = $this->stringOpt('name');
        $expandAll = (bool) $this->get('expand_all');
        $rootId = $this->resolveId('xf-tree');

        $attrs = Html::attrs([
            'class' => Html::cls('xf-tree', $this->scalarOpt('class')),
            'id' => $rootId,
            'role' => 'tree',
            'aria-label' => $this->stringOpt('aria_label', '树形列表'),
            'data-xf-tree' => '',
            ...($name !== '' ? ['data-xf-tree-name' => $name] : []),
        ]);

        return '<div'.$attrs.'>'.$this->renderNodes($items, 1, $selected, $name, $expandAll)
            .$this->renderSchema(null, ['wrapper' => false]).'</div>';
    }

    /** 递归渲染节点与子节点组 */
    protected function renderNodes(array $items, int $level, array $selected, string $name, bool $expandAll): string
    {
        $html = '';
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $children = is_array($item['children'] ?? null) ? $item['children'] : [];
            $hasChildren = $children !== [];
            $expanded = $expandAll || ! empty($item['expanded']);
            $id = $item['id'] ?? null;
            $idStr = is_scalar($id) ? (string) $id : '';
            $label = $this->scalarText($item['label'] ?? $item['text'] ?? '');
            if ($label === '') {
                continue;
            }
            $isChecked = $idStr !== '' && in_array($idStr, $selected, true);
            $disabled = ! empty($item['disabled']);
            $url = $item['url'] ?? null;

            $nodeAttrs = Html::attrs([
                'class' => 'xf-tree-node'.($disabled ? ' is-disabled' : ''),
                'role' => 'treeitem',
                'aria-level' => $level,
                'aria-expanded' => $hasChildren ? ($expanded ? 'true' : 'false') : null,
                'aria-selected' => ($name !== '' || ! empty($item['selected'])) ? ($isChecked || ! empty($item['selected']) ? 'true' : 'false') : null,
                'aria-disabled' => $disabled ? 'true' : null,
                ...($idStr !== '' ? ['data-id' => $idStr] : []),
            ]);

            $html .= '<div'.$nodeAttrs.'><div class="xf-tree-row" tabindex="-1">';
            if ($hasChildren) {
                $html .= '<button type="button" class="xf-tree-toggle" data-xf-tree-toggle aria-label="'.($expanded ? '折叠' : '展开').'：'.$this->escape($label).'"'
                    .($disabled ? ' disabled' : '').'>'
                    .'<i class="ti '.($expanded ? 'ti-chevron-down' : 'ti-chevron-right').'" aria-hidden="true"></i></button>';
            } else {
                $html .= '<span class="xf-tree-spacer" aria-hidden="true"></span>';
            }
            if ($name !== '') {
                $checkAttrs = Html::attrs([
                    'class' => 'form-check-input xf-tree-leaf',
                    'type' => 'checkbox',
                    'name' => $name,
                    'value' => $idStr,
                    'aria-label' => '选择：'.$label,
                    'checked' => $isChecked,
                    'disabled' => $disabled,
                ]);
                $html .= '<input'.$checkAttrs.'>';
            }
            $icon = $item['icon'] ?? null;
            if (is_scalar($icon) && (string) $icon !== '') {
                $html .= '<i class="'.$this->escape($this->iconClass($icon)).' me-1" aria-hidden="true"></i>';
            }
            if (is_scalar($url) && (string) $url !== '') {
                $html .= '<a href="'.$this->escape($this->safeUrl((string) $url)).'" class="xf-tree-label text-reset text-decoration-none">'.$this->escape($label).'</a>';
            } else {
                $html .= '<span class="xf-tree-label">'.$this->escape($label).'</span>';
            }
            if (isset($item['badge'])) {
                $html .= '<span class="badge text-bg-secondary ms-auto">'.$this->text($item['badge']).'</span>';
            }
            $html .= '</div>';
            if ($hasChildren) {
                $childrenHtml = $this->renderNodes($children, $level + 1, $selected, $name, $expandAll);
                $html .= '<div class="xf-tree-children" role="group"'.($expanded ? '' : ' hidden').'>'.$childrenHtml.'</div>';
            }
            $html .= '</div>';
        }

        return $html;
    }

    /** 归一化选中值：支持数组、逗号分隔字符串与关联数组键 */
    protected function normalizeSelected(mixed $value): array
    {
        if (is_string($value)) {
            $value = array_filter(array_map('trim', explode(',', $value)), static fn (string $part): bool => $part !== '');
        }
        if (! is_array($value)) {
            return [];
        }
        $result = [];
        foreach ($value as $key => $item) {
            if (is_scalar($item)) {
                $result[] = (string) $item;
            } elseif (is_array($item) && isset($item['id']) && is_scalar($item['id'])) {
                $result[] = (string) $item['id'];
            } elseif (is_string($key)) {
                $result[] = $key;
            }
        }

        return array_values(array_unique($result));
    }
}
