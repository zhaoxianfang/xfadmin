<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\UI;

use zxf\XfAdmin\Components\Component;

/**
 * 原生拖拽排序列表（不依赖 SortableJS）
 *
 * 用浏览器原生 HTML5 drag & drop 实现排序，拖拽结束后：
 *  - 更新隐藏表单字段（供表单提交新的顺序）；
 *  - 派发 `xf:sorted` 自定义事件（detail 含 ids 与容器信息），便于业务监听。
 *
 * XfAdmin::sortableList([
 *     'name' => 'sort_order',   // 隐藏字段名（提交逗号分隔的 id 列表；留空则不输出隐藏字段）
 *     'handle' => true,        // 是否显示拖拽手柄
 *     'items' => [
 *         ['id' => '1', 'label' => '第一项', 'meta' => '说明文字', 'icon' => 'ti ti-grip-vertical'],
 *         ['id' => '2', 'label' => '第二项'],
 *     ],
 * ])
 */
class SortableList extends Component
{
    protected function defaults(): array
    {
        return [
            'items' => [],
            'name' => null,
            'handle' => true,
        ];
    }

    protected function html(): string
    {
        $items = array_values((array) $this->get('items', []));
        if ($items === []) {
            return '';
        }
        $ids = [];
        $rows = '';
        foreach ($items as $item) {
            if (! is_array($item)) {
                $item = ['label' => (string) $item];
            }
            $id = isset($item['id']) && is_scalar($item['id']) ? (string) $item['id'] : '';
            if ($id !== '') {
                $ids[] = $id;
            }
            $label = (string) ($item['label'] ?? $item['title'] ?? '');
            $meta = (string) ($item['meta'] ?? '');
            $icon = (string) ($item['icon'] ?? '');

            $handle = $this->get('handle')
                ? '<i class="ti ti-grip-vertical xf-sortable-handle text-muted me-2" aria-hidden="true"></i>'
                : '';
            $iconHtml = $icon !== '' ? '<i class="'.$this->escape($icon).' me-2" aria-hidden="true"></i>' : '';
            $metaHtml = $meta !== '' ? '<small class="text-muted d-block">'.$this->escape($meta).'</small>' : '';

            $rows .= '<li class="xf-sortable-item list-group-item d-flex align-items-center" draggable="true"'
                .' tabindex="0" role="listitem" aria-label="'.$this->escape($label !== '' ? $label : '排序项').'（Alt+上下键调整顺序）"'
                .' data-xf-sort-id="'.$this->escape($id).'">'
                .$handle.$iconHtml.'<span class="xf-sortable-label">'.$this->escape($label).'</span>'.$metaHtml.'</li>';
        }

        $name = $this->stringOpt('name');
        $hidden = $name !== ''
            ? '<input type="hidden" name="'.$this->escape($name).'" value="'.$this->escape(implode(',', $ids)).'" data-xf-sort-input>'
            : '';

        return '<div'.$this->attrs($this->initAttrs('sortableList', ['name' => $name])).'>'
            .$hidden.'<ul class="xf-sortable-list list-group">'.$rows.'</ul></div>';
    }
}
