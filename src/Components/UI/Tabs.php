<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\UI;

use zxf\XfAdmin\Components\Component;
use zxf\XfAdmin\Support\Html;

/**
 * 选项卡（tabs / pills / 垂直 / 图标 / 淡入动画）
 *
 * XfAdmin::tabs([
 *     'style' => 'tabs',                 // tabs | pills | underline
 *     'items' => [
 *         ['title' => '基本信息', 'icon' => 'ti ti-home', 'content' => '...', 'active' => true],
 *         ['title' => '安全设置', 'content' => $form],
 *     ],
 *     'justified' => false,
 *     'vertical'  => false,
 *     'fade'      => true,
 *     'badge'     => 每个 item 可带 'badge' => '新' 或 ['text' => '谨慎', 'class' => 'bg-warning'],
 *     'footer'    => '<button ...>提交</button>',   // 整个 tab-content 下方的公共区域（如统一提交按钮）
 *     'form'      => ['action' => '/save', 'method' => 'POST'],  // 用表单包裹全部面板 + footer（多标签一次提交）
 *     'persist'   => false,     // true=记住激活页签（localStorage 按本 Tabs 实例 id 隔离）；字符串=自定义存储 key
 *     'hash_sync' => false,     // true=与 URL #hash 同步，刷新/分享可直达指定页签
 *     'keyboard'  => false,     // true=支持 ←/→/Home/End 键盘切换页签（ARIA roving tabindex）
 * ])
 *
 * 多 Tabs 同页隔离约定：
 *  - 每个 Tabs 实例自动分配唯一 id（xf-tabs-N），item 自定义 id 会自动加实例前缀，
 *    因此同一页面放任意多个 Tabs（含嵌套）都不会出现重复 id；
 *  - 交互事件（persist / hash_sync / keyboard / 表格列宽重算）只监听本实例容器，
 *    不会串扰同页其他 Tabs 或其中的表格。
 */
class Tabs extends Component
{
    /**
     * defaults（protected实例方法）
     *
     * @return array result
     */
    protected function defaults(): array
    {
        return [
            'style' => 'tabs',
            'items' => [],
            'justified' => false,
            'vertical' => false,
            'fade' => true,
            'footer' => null,
            'form' => null,
            'persist' => false,
            'hash_sync' => false,
            'keyboard' => false,
        ];
    }

    /**
     * html（protected实例方法）
     *
     * @return string result
     */
    protected function html(): string
    {
        // 实例级唯一 id：同页多个 Tabs（含嵌套）各自独立，item 自定义 id 也自动加前缀，
        // 保证任意多个 Tabs + 任意多个表格共存时 DOM id 全局唯一、互不干扰。
        $instanceId = $this->resolveId('xf-tabs');
        // 键名容错：items / tabs 等价；每项 title / label / text 等价
        $items = array_values((array) $this->get('items', []));
        if ($items === []) {
            $items = array_values((array) $this->get('tabs', []));
        }
        foreach ($items as &$it) {
            // 标量（字符串）容错：非数组项按 title 处理，避免 PHP 8 下标访问致命错误
            if (! is_array($it)) {
                $it = ['title' => (string) $it];

                continue;
            }
            if (! isset($it['title'])) {
                $it['title'] = $it['label'] ?? $it['text'] ?? '';
            }
        }
        unset($it);
        if ($items !== [] && ! array_filter($items, fn ($i) => ! empty($i['active']))) {
            $items[0]['active'] = true;
        }
        // style 白名单：tabs | pills | underline，非法值回退默认 tabs，防止任意 class 注入
        $navClass = Html::cls('nav', 'nav-'.$this->enum($this->get('style'), ['tabs', 'pills', 'underline'], 'tabs'), [
            'nav-justified' => $this->get('justified'),
            'flex-column' => $this->get('vertical'),
        ]);

        $nav = '<ul class="'.$navClass.'" role="tablist">';
        $pane = '';
        $usedPaneIds = [];
        foreach ($items as $item) {
            // item 显式 id 统一加实例前缀，避免同页多个 Tabs 写相同 id 时冲突；
            // 若同一 Tabs 内多个 item 仍写了重复 id，自动追加序号，保证 DOM id 全局唯一。
            $customPaneId = isset($item['id']) && is_scalar($item['id']) ? trim((string) $item['id']) : '';
            $safePaneId = $customPaneId !== '' ? preg_replace('/[^A-Za-z0-9_-]/', '', $customPaneId) : '';
            $paneId = $safePaneId !== '' ? $instanceId.'-'.$safePaneId : $this->uid('xf-tab');
            if (isset($usedPaneIds[$paneId])) {
                $suffix = 2;
                while (isset($usedPaneIds[$paneId.'-'.$suffix])) {
                    $suffix++;
                }
                $paneId .= '-'.$suffix;
            }
            $usedPaneIds[$paneId] = true;
            $tabId = $paneId.'-tab';
            $active = ! empty($item['active']);
            $icon = isset($item['icon']) ? '<i class="'.$this->escape($item['icon']).' me-1"></i>' : '';
            $badge = '';
            if (! empty($item['badge'])) {
                $b = is_array($item['badge']) ? $item['badge'] : ['text' => $item['badge']];
                $badge = ' <span class="badge '.$this->escape($b['class'] ?? 'bg-danger-subtle text-danger').'">'.$this->escape($b['text'] ?? '').'</span>';
            }
            // 完整 ARIA tabs 模式：aria-selected / aria-controls / roving tabindex，
            // 供屏幕阅读器与键盘导航正确识别当前页签与对应面板。
            $nav .= '<li class="nav-item" role="presentation">'
                .'<a href="#'.$this->escape($paneId).'" id="'.$this->escape($tabId).'" data-bs-toggle="tab" role="tab"'
                .' aria-controls="'.$this->escape($paneId).'"'
                .' aria-selected="'.($active ? 'true' : 'false').'"'
                .' tabindex="'.($active ? '0' : '-1').'"'
                .' class="'.Html::cls('nav-link', ['active' => $active, 'disabled' => ! empty($item['disabled'])]).'">'
                .$icon.$this->escape($item['title'] ?? '').$badge.'</a></li>';

            $pane .= '<div class="'.Html::cls('tab-pane', ['fade' => $this->get('fade'), 'show' => $active && $this->get('fade'), 'active' => $active]).'" id="'.$this->escape($paneId).'" role="tabpanel" aria-labelledby="'.$this->escape($tabId).'">'
                .$this->raw($item['content'] ?? '').'</div>';
        }
        $nav .= '</ul>';

        $content = '<div class="tab-content pt-3">'.$pane.'</div>';

        // 公共底部区域（如统一提交按钮）
        $footer = $this->get('footer');
        $footerHtml = $footer !== null && $footer !== ''
            ? '<div class="xf-tabs-footer border-top pt-3 mt-2">'.$this->raw($footer).'</div>'
            : '';

        // 表单包裹：全部面板字段 + footer 一次提交
        $form = $this->get('form');
        if (is_array($form)) {
            $body = '<form'.Html::attrs(array_filter([
                // action 走 safeUrl 白名单，拦截 javascript: 等伪协议
                'action' => $this->safeUrl($form['action'] ?? ''),
                'method' => strtoupper($form['method'] ?? 'POST') === 'GET' ? 'GET' : 'POST',
                'id' => $form['id'] ?? null,
                'data-xf' => ! empty($form['ajax']) ? 'form' : null,
            ], fn ($v) => $v !== null)).'>'.($form['hidden'] ?? '').$content.$footerHtml.'</form>';
        } else {
            $body = $content.$footerHtml;
        }
        // 实例级交互配置：交给 xfadmin.js 的 tabs widget，只作用于本容器内部，
        // 保证同页多个 Tabs（含嵌套）与其中的多个表格互不干扰。
        $widgetConfig = [
            'id' => $instanceId,
            'persist' => $this->get('persist'),
            'hash' => (bool) $this->get('hash_sync'),
            'keyboard' => (bool) $this->get('keyboard'),
        ];
        $rootAttrs = [
            'id' => $instanceId,
            'data-xf' => 'tabs',
            'data-xf-config' => json_encode($widgetConfig, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP),
        ];
        if ($this->get('vertical')) {
            return '<div'.$this->attrs($rootAttrs + ['class' => 'd-flex gap-3']).'><div>'.$nav.'</div><div class="flex-grow-1">'.$body.'</div></div>';
        }

        return '<div'.$this->attrs($rootAttrs).'>'.$nav.$body.'</div>';
    }
}
