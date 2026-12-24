<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\UI;

use zxf\XfAdmin\Components\Component;

/**
 * 图标集合展示（icons-flags.html / icons-lucide.html / icons-tabler.html）
 *
 * XfAdmin::iconSet([
 *     'set' => 'tabler',  // tabler | flag | lucide
 *     'icons' => ['ti-home', 'ti-user', 'ti-settings', 'ti-search', ...],
 *     'columns' => 6,
 *     'searchable' => true,
 * ])
 */
class IconSet extends Component
{
    /**
     * defaults（protected实例方法）
     *
     * @return array result
     */
    protected function defaults(): array
    {
        return [
            'set' => 'tabler',
            'icons' => [],
            'columns' => 6,
            'searchable' => true,
        ];
    }

    /**
     * html（protected实例方法）
     *
     * @return string result
     */
    protected function html(): string
    {
        $set = $this->stringOpt('set', 'tabler');
        $icons = (array) $this->get('icons', []);
        $columns = $this->intOpt('columns', 6);
        $searchable = (bool) $this->get('searchable', true);

        $prefixId = $this->uid('xf-icons');

        $html = '';

        if ($searchable) {
            // 搜索交互统一由 xfadmin.js 的 XFAdmin.bindIconSet 事件委派接管，
            // 不输出内联 oninput，保证严格 CSP 下可用且不污染 HTML 标签配平
            $html .= '<div class="mb-4"><div class="input-group" style="max-width:400px"><span class="input-group-text"><i class="ti ti-search" aria-hidden="true"></i></span>';
            $html .= '<input type="search" class="form-control" id="'.$this->escape($prefixId.'-search').'"'
                .' placeholder="搜索图标..." aria-label="搜索图标" data-xf-icon-search="'.$this->escape($prefixId).'"></div></div>';
        }
        $colClass = 'row-cols-sm-'.min(12, max(2, (int) (12 / max(1, min(6, $columns)))));
        $html .= '<div id="'.$this->escape($prefixId).'" class="row row-cols-2 '.$colClass.' row-cols-xl-'.(12 / max(1, min(4, (int) ($columns / 2)))).' g-2">';

        if (empty($icons)) {
            $icons = $this->getDefaultTablerIcons();
        }
        foreach ($icons as $icon) {
            if (is_string($icon)) {
                $name = $icon;
                $cls = match ($set) {
                    'flag' => 'fi fi-'.$name,
                    'lucide' => 'lucide-'.$name,
                    default => 'ti ti-'.$name,
                };
            } else {
                $icon = (array) $icon;
                $name = $this->scalarText($icon['name'] ?? '');
                $cls = $this->scalarText($icon['class'] ?? ('ti ti-'.$name));
            }
            $html .= '<div class="col"><div class="card xf-icon-card border"><div class="card-body text-center py-3">';
            $html .= '<i class="'.$this->escape($cls).' fs-24 mb-2 d-block"></i>';
            $html .= '<small class="text-muted xf-icon-name d-block text-truncate" title="'.$this->escape($name).'">'.$this->escape($name).'</small>';
            if ($searchable) {
                $html .= '<small class="text-muted xf-icon-name" style="display:none">'.$this->escape($cls).'</small>';
            }
            $html .= '</div></div></div>';
        }
        // 说明：上方 empty($icons) 时已填充默认 Tabler 图标，此处 $icons 不可能为空，
        // 原有的「未指定图标列表」空态分支不可达，已删除
        $html .= '</div>';

        return $html;
    }

    /**
     * get Default Tabler Icons（private实例方法）
     *
     * @return array result
     */
    private function getDefaultTablerIcons(): array
    {
        return [
            'home', 'user', 'settings', 'search', 'bell', 'mail', 'calendar', 'file', 'folder',
            'heart', 'star', 'check', 'x', 'plus', 'minus', 'trash', 'edit', 'eye',
            'lock', 'unlock', 'download', 'upload', 'refresh', 'share', 'bookmark', 'flag',
            'phone', 'device-mobile', 'laptop', 'server', 'database', 'chart-bar', 'chart-line',
            'map-pin', 'truck', 'shopping-cart', 'credit-card', 'building', 'globe', 'camera',
            'video', 'music', 'mic', 'volume', 'sun', 'moon', 'cloud', 'wifi', 'bluetooth',
        ];
    }
}
