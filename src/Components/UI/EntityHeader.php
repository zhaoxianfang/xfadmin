<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\UI;

use zxf\XfAdmin\Components\Actions\Action;
use zxf\XfAdmin\Components\Component;
use zxf\XfAdmin\Components\Concerns\HasSchema;
use zxf\XfAdmin\Support\Html;

/**
 * 实体详情头（对标 Backpack Show/Edit 页头，Filament Header Actions）
 *
 * 将「返回列表 + 面包屑 + 图标 + 标题/副标题 + 状态/标签 + 元信息 + 右侧动作」
 * 收敛为一个可链式、可嵌套的声明式组件，所有动作均支持 Action 的权限与确认语义，
 * 状态标签与按钮样式复用包内 StatusTag / Button，保证全站视觉与交互统一。
 *
 * XfAdmin::entityHeader([
 *     'title' => '订单 #10086',
 *     'subtitle' => '创建于 2026-08-15',
 *     'back_url' => '/orders',
 *     'status' => ['text' => '已完成', 'type' => 'success', 'dot' => true],
 *     'meta' => [['label' => '客户', 'value' => '张三']],
 *     'actions' => [
 *         Action::make('编辑')->variant('primary')->url('/orders/10086/edit'),
 *         Action::make('删除')->variant('danger')->post('/orders/10086')->confirm('确认删除？'),
 *     ],
 * ])
 */
class EntityHeader extends Component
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
            'title' => '',
            'subtitle' => null,
            'icon' => null,
            'back_url' => null,
            'back_text' => '返回列表',
            'breadcrumb' => [],     // 面包屑项 [{text,url}]，留空则不输出
            'status' => null,       // 状态标签：StatusTag 配置数组或纯文本
            'badges' => [],         // 附加标签组 [{text,type}]
            'meta' => [],           // 元信息 [{label,value}]
            'actions' => [],        // 右侧动作：Action 对象 / 按钮配置数组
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
        $title = $this->text($this->get('title'));
        $subtitle = $this->get('subtitle');
        $icon = $this->get('icon');

        $html = '<div'.$this->attrs(['class' => Html::cls('xf-entity-header', $this->scalarOpt('class'))]).'>';

        // 顶行：返回按钮 + 面包屑
        $top = '';
        $backUrl = $this->get('back_url');
        if (is_scalar($backUrl) && (string) $backUrl !== '') {
            $top .= '<a href="'.$this->escape($this->safeUrl((string) $backUrl)).'" class="btn btn-sm btn-ghost-secondary xf-entity-back">'
                .'<i class="ti ti-arrow-left me-1" aria-hidden="true"></i>'.$this->text($this->scalarOpt('back_text', '返回列表')).'</a>';
        }
        $crumbs = $this->arrayOpt('breadcrumb');
        if ($crumbs !== []) {
            $top .= '<nav aria-label="面包屑"><ol class="breadcrumb xf-entity-breadcrumb mb-0">';
            foreach ($crumbs as $crumb) {
                $crumb = (array) $crumb;
                $label = $this->text($crumb['text'] ?? $crumb['label'] ?? '');
                $url = $crumb['url'] ?? null;
                $top .= '<li class="breadcrumb-item'.(! isset($url) ? ' active' : '').'">'
                    .(is_scalar($url) && (string) $url !== ''
                        ? '<a href="'.$this->escape($this->safeUrl((string) $url)).'">'.$label.'</a>'
                        : $label)
                    .'</li>';
            }
            $top .= '</ol></nav>';
        }
        if ($top !== '') {
            $html .= '<div class="xf-entity-top d-flex flex-wrap align-items-center gap-2 mb-3">'.$top.'</div>';
        }

        // 主行：标题 + 状态 + 操作区
        $html .= '<div class="xf-entity-main d-flex flex-wrap align-items-start justify-content-between gap-3">';
        $html .= '<div class="xf-entity-identity d-flex align-items-start gap-3">';
        if (is_scalar($icon) && (string) $icon !== '') {
            $html .= '<span class="avatar-lg rounded bg-primary-subtle text-primary d-flex align-items-center justify-content-center flex-shrink-0">'
                .'<i class="'.$this->escape($this->iconClass($icon)).' fs-3" aria-hidden="true"></i></span>';
        }
        $html .= '<div><h1 class="xf-entity-title h3 mb-1">'.($title !== '' ? $title : '&nbsp;').'</h1>';
        if ($subtitle !== null && $subtitle !== '') {
            $html .= '<div class="xf-entity-subtitle text-muted small">'.$this->text($subtitle).'</div>';
        }
        $statusHtml = $this->renderStatus();
        $badgeHtml = '';
        foreach ($this->arrayOpt('badges') as $badge) {
            $badge = is_array($badge) ? $badge : ['text' => $badge];
            $badgeHtml .= StatusTag::make([
                'text' => $badge['text'] ?? $badge['label'] ?? '',
                'type' => $badge['type'] ?? 'primary',
                'dot' => (bool) ($badge['dot'] ?? false),
            ])->render();
        }
        if ($statusHtml !== '' || $badgeHtml !== '') {
            $html .= '<div class="xf-entity-tags d-flex flex-wrap align-items-center gap-2 mt-2">'.$statusHtml.$badgeHtml.'</div>';
        }
        $html .= '</div></div>';

        $actionsHtml = $this->renderActions();
        if ($actionsHtml !== '') {
            $html .= '<div class="xf-entity-actions" role="group" aria-label="实体操作">'.$actionsHtml.'</div>';
        }
        $html .= '</div>';

        // 元信息条
        $metaHtml = '';
        foreach ($this->arrayOpt('meta') as $meta) {
            $meta = (array) $meta;
            $label = $this->text($meta['label'] ?? '');
            $value = $this->text($meta['value'] ?? '');
            if ($label === '' && $value === '') {
                continue;
            }
            $metaHtml .= '<div class="xf-entity-meta-item">'
                .($label !== '' ? '<span class="text-muted">'.$label.'：</span>' : '')
                .'<span class="fw-medium">'.$value.'</span></div>';
        }
        if ($metaHtml !== '') {
            $html .= '<div class="xf-entity-meta d-flex flex-wrap gap-3 mt-3 pt-3 border-top small">'.$metaHtml.'</div>';
        }

        // Schema 子组件（可追加任意视图/统计/表单片段）
        $html .= $this->renderSchema(null, ['wrapper' => false]);
        $html .= '</div>';

        return $html;
    }

    /** 渲染状态标签（标量视为纯文本，数组走 StatusTag） */
    protected function renderStatus(): string
    {
        $status = $this->get('status');
        if ($status === null || $status === '') {
            return '';
        }
        $config = is_array($status) ? $status : ['text' => $status];

        return StatusTag::make($config)->render();
    }

    /** 渲染右侧动作（Action 自动继承 authorize / visible，数组配置复用 Button） */
    protected function renderActions(): string
    {
        $items = is_array($this->get('actions')) ? $this->get('actions') : [];
        $html = '';
        foreach ($items as $item) {
            if ($item instanceof Action) {
                $html .= $item->render();

                continue;
            }
            if (is_string($item) && $item !== '') {
                $html .= $item;

                continue;
            }
            if (is_array($item)) {
                $html .= Button::make($item)->render();
            }
        }
        if ($this->hasSchema()) {
            // 具名插槽 actions 用于追加细粒度按钮或下拉菜单
            $html .= $this->renderSlot('actions');
        }

        return $html;
    }
}
