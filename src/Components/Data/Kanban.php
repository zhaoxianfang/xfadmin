<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\Data;

use zxf\XfAdmin\Components\Component;
use zxf\XfAdmin\XfAdmin;

/**
 * 看板（kanban）组件 —— 对齐 INSPINIA project-kanban.html
 *
 * 结构（与模板完全一致）：
 *   .kanban-app > .card(.card-header 搜索/新增 + .card-body.p-0 > .kanban-content)
 *     > .kanban-board(列) > .kanban-item(列头) + .kanban-board-group(data-simplebar, data-column)
 *       > ul[data-kanban-list][data-plugins=sortable] > li.kanban-item > .card.shadow.border-light
 *
 * XfAdmin::kanban([
 *     'columns' => [
 *         ['id'=>'todo','title'=>'待办','variant'=>'danger',
 *          'cards'=>[
 *             ['title'=>'设计首页','label'=>'设计','variant'=>'info','text'=>'…','members'=>['users/user-1.jpg'],
 *              'due'=>'今天','progress'=>60,'comments'=>3,'attachments'=>1],
 *          ]],
 *     ],
 *     'search' => true,            // 顶栏搜索框
 *     'addText' => '新建卡片',      // 列头 / 顶栏新增按钮文案
 * ])
 */
class Kanban extends Component
{
    /**
     * defaults（protected实例方法）
     *
     * @return array result
     */
    protected function defaults(): array
    {
        return [
            'columns' => [],
            'search' => true,
            'addText' => '新建卡片',
            'class' => '',
        ];
    }

    /**
     * html（protected实例方法）
     *
     * @return string result
     */
    protected function html(): string
    {
        $columns = (array) $this->get('columns', []);
        $search = $this->get('search');
        $addText = $this->get('addText');
        $id = $this->uid('kanban');

        // 顶栏：搜索 + 全局新增（对齐 xfadmin .xf-kanban 体系）
        $header = '<div class="card-header border-light align-items-center gap-2">';
        if ($search) {
            $header .= '<div class="app-search flex-grow-1" style="max-width:320px">'
                .'<input type="text" class="form-control" placeholder="搜索任务…" data-kanban-search>'
                .'<span class="app-search-icon"><i class="ti ti-search"></i></span></div>';
        }
        $header .= '<div class="ms-auto d-flex align-items-center gap-2">';
        $header .= '<button type="button" class="btn btn-primary btn-sm" data-kanban-add><i class="ti ti-plus me-1"></i>'.$this->escape($addText).'</button>';
        $header .= '</div></div>';

        $boards = '';
        foreach ($columns as $col) {
            $col = (array) $col;
            $colId = (string) ($col['id'] ?? 'col');
            $cards = (array) ($col['cards'] ?? []);
            $variant = $this->enum($col['variant'] ?? 'primary', self::ENUM_VARIANT, 'primary');

            // 列根：.xf-kanban-col[data-column]，内含列头(.xf-kanban-head) + 卡片体(.xf-kanban-body[data-kanban-list])
            $boards .= '<div class="xf-kanban-col" data-column="'.$this->escape($colId).'">';
            $boards .= '<div class="xf-kanban-head d-flex align-items-center py-2 px-3">';
            $boards .= '<h5 class="m-0"><i class="ti ti-point-filled text-'.$variant.' me-2"></i>'
                .$this->escape($col['title'] ?? '').' <span class="xf-kanban-count text-muted fw-normal">('.count($cards).')</span></h5>';
            $boards .= '<a href="#" class="ms-auto btn btn-sm btn-icon rounded-circle btn-soft-'.$variant.'" data-kanban-add title="'.$this->escape($addText).'"><i class="ti ti-plus"></i></a>';
            $boards .= '</div>';

            $boards .= '<div class="xf-kanban-body px-3 pb-3" data-kanban-list data-plugins="sortable">';
            foreach ($cards as $c) {
                $boards .= $this->renderCard((array) $c);
            }
            $boards .= '</div>'; // /.xf-kanban-body

            $boards .= '</div>'; // /.xf-kanban-col
        }
        // class 选项：仅放行合法 CSS 类名字符（字母/数字/-_ 与空白分隔），剥离其余字符
        $extraCls = $this->iconClass($this->scalarOpt('class'));
        $html = '<div class="xf-kanban '.$this->escape(trim($extraCls)).'" id="'.$id.'" data-xf="kanban">';
        $html .= '<div class="card h-100 mb-0 flex-grow-1">';
        $html .= $header;
        $html .= '<div class="card-body p-0"><div class="kanban-content bg-light bg-opacity-40 d-flex gap-3 flex-wrap">'.$boards.'</div></div>';
        $html .= '</div></div>';

        return $html;
    }

    // 单张卡片（对齐 xfadmin .xf-kanban-card 体系，供 JS 拖拽/搜索挂载）
    /**
     * render Card（protected实例方法）
     *
     * @param  array  $c  c
     * @return string result
     */
    protected function renderCard(array $c): string
    {
        $variant = $this->enum($c['variant'] ?? 'primary', self::ENUM_VARIANT, 'primary');
        // json_encode 失败（如循环引用/非法 UTF-8）时回退 '{}'，避免 data-item 输出 false
        $item = json_encode([
            'id' => $c['id'] ?? null,
            'title' => $c['title'] ?? '',
            'label' => $c['label'] ?? '',
            'text' => $c['text'] ?? '',
        ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?: '{}';

        $html = '<a href="#" class="xf-kanban-card card shadow border-light mb-2 text-reset text-decoration-none" data-item="'.$this->escape($item).'"><div class="card-body">';

        // 顶部：标签徽标（badge-soft + ti-point-filled）+ 操作下拉
        $html .= '<div class="d-flex align-items-center mb-2">';
        if (! empty($c['label'])) {
            $html .= '<span class="badge p-1 badge-soft-'.$variant.'"><i class="ti ti-point-filled"></i> '.$this->escape($c['label']).'</span>';
        }
        $html .= '<div class="ms-auto"><div class="dropdown">'
            .'<a href="#" class="btn btn-icon btn-sm btn-ghost-light text-muted" data-bs-toggle="dropdown" aria-expanded="false"><i class="ti ti-dots-vertical fs-xl"></i></a>'
            .'<ul class="dropdown-menu dropdown-menu-end">'
            .'<li><a class="dropdown-item" href="#"><i class="ti ti-edit me-2"></i>编辑</a></li>'
            .'<li><a class="dropdown-item text-danger" href="#"><i class="ti ti-trash me-2"></i>删除</a></li>'
            .'</ul></div></div>';
        $html .= '</div>';

        // 标题（.xf-kanban-card-title 供 JS 读取文本）
        if (! empty($c['title'])) {
            $html .= '<h5 class="xf-kanban-card-title mb-3">'.$this->escape($c['title']).'</h5>';
        }
        if (! empty($c['text'])) {
            $html .= '<p class="text-muted mb-2">'.$this->escape($c['text']).'</p>';
        }
        // 底部：成员头像组 + 截止日期 + 可选 评论/附件
        $meta = '';
        if (! empty($c['comments']) || ! empty($c['attachments'])) {
            $meta .= '<div class="d-flex align-items-center gap-3 text-muted small mt-2">';
            if (! empty($c['comments'])) {
                $meta .= '<span><i class="ti ti-message-2 me-1"></i>'.(int) $c['comments'].'</span>';
            }
            if (! empty($c['attachments'])) {
                $meta .= '<span><i class="ti ti-paperclip me-1"></i>'.(int) $c['attachments'].'</span>';
            }
            $meta .= '</div>';
        }
        $members = (array) ($c['members'] ?? []);
        $due = (string) ($c['due'] ?? '');
        if ($members || $due || $meta) {
            $html .= '<div class="d-flex justify-content-between align-items-center">';
            if ($members) {
                $html .= '<div class="avatar-group avatar-group-xs">';
                foreach ($members as $m) {
                    // 尺寸类须挂 .avatar 包裹元素（而非 img）：否则 .avatar > img{width:100%}
                    // 优先级高于 img.avatar-xs，会按原图尺寸撑爆卡片
                    $html .= '<span class="avatar avatar-xs"><img src="'.$this->escape(XfAdmin::img((string) $m)).'" class="img-fluid rounded-circle" alt=""></span>';
                }
                $html .= '</div>';
            } else {
                $html .= '<span></span>';
            }
            if ($due) {
                $html .= '<div class="d-flex align-items-center gap-1 text-muted small"><i class="ti ti-calendar-time fs-lg"></i><span>'.$this->escape($due).'</span></div>';
            }
            $html .= '</div>';
            $html .= $meta;
        }
        // 进度条
        if (isset($c['progress']) && $c['progress'] !== '' && $c['progress'] !== null) {
            // 进度夹紧 0-100，避免负值/超界值破坏进度条渲染
            $p = max(0, min(100, (int) $c['progress']));
            $html .= '<div class="mt-3"><div class="d-flex justify-content-between mb-1"><span class="text-muted small">进度</span><span class="small fw-medium">'.$p.'%</span></div>'
                .'<div class="progress" style="height:5px"><div class="progress-bar bg-'.$variant.'" style="width:'.$p.'%"></div></div></div>';
        }
        $html .= '</div></a>';

        return $html;
    }

    /**
     * assets（public实例方法）
     *
     * @return array result
     */
    public function assets(): array
    {
        return ['sortablejs', 'simplebar'];
    }
}
