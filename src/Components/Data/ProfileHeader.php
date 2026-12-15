<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\Data;

use zxf\XfAdmin\Components\Component;
use zxf\XfAdmin\XfAdmin;

/**
 * 个人资料头部（pages-profile.html / ecommerce-seller-details.html）
 *
 * XfAdmin::profileHeader([
 *     'cover'   => 'stock/small-10.jpg',
 *     'avatar'  => 'users/avatar-1.jpg',
 *     'name'    => '张三',
 *     'role'    => '前端工程师',
 *     'location'=> '深圳',
 *     'stats'   => [
 *         ['label' => '关注', 'value' => '2.5k'],
 *         ['label' => '粉丝', 'value' => '13k'],
 *     ],
 *     'actions' => '按钮HTML',
 *     'tabs'    => [['label' => '概览', 'active' => true, 'href' => '#o'], ...],
 * ])
 */
class ProfileHeader extends Component
{
    /**
     * defaults（protected实例方法）
     *
     * @return array result
     */
    protected function defaults(): array
    {
        return [
            'cover' => null,
            'avatar' => 'users/avatar-1.jpg',
            'name' => '',
            'role' => null,
            'location' => null,
            'stats' => [],
            'actions' => null,
            'tabs' => [],
            'verified' => false,
        ];
    }

    /**
     * html（protected实例方法）
     *
     * @return string result
     */
    protected function html(): string
    {
        $html = '<div'.$this->attrs(['class' => 'card overflow-hidden']).'>';

        // 封面：background 走 cssBackground 白名单校验，防止 style 属性注入
        if ($this->get('cover')) {
            $bg = $this->cssBackground('url('.$this->escape(XfAdmin::img($this->stringOpt('cover'))).')');
            $html .= '<div class="profile-cover" style="height:180px;background:'.$bg.' center/cover no-repeat;"></div>';
        } else {
            $html .= '<div class="profile-cover bg-primary" style="height:120px;"></div>';
        }
        $html .= '<div class="card-body">';
        $html .= '<div class="d-flex flex-wrap align-items-center gap-3" style="margin-top:-56px;">';
        // 个人主页大头像：INSPINIA 规范 .avatar 包裹（avatar-xxl=80px）+ 白色描边压在封面上
        $html .= '<span class="avatar avatar-xxl flex-shrink-0"><img src="'.$this->escape(XfAdmin::img($this->stringOpt('avatar'))).'" class="img-fluid rounded-circle border border-3 border-white bg-white" alt="avatar" style="object-fit:cover;"></span>';
        $html .= '<div class="flex-grow-1" style="margin-top:56px;">';
        $html .= '<h4 class="mb-1">'.$this->escape($this->get('name'));
        if ($this->get('verified')) {
            $html .= ' <i class="ti ti-rosette-discount-check-filled text-primary"></i>';
        }
        $html .= '</h4>';
        $meta = array_values(array_filter([$this->stringOpt('role'), $this->stringOpt('location')], static fn ($v) => $v !== ''));
        if ($meta) {
            $html .= '<p class="text-muted mb-0">'.$this->escape(implode(' · ', $meta)).'</p>';
        }
        $html .= '</div>';

        if ($this->get('actions')) {
            $html .= '<div style="margin-top:56px;">'.$this->raw($this->get('actions')).'</div>';
        }
        $html .= '</div>';

        // 统计
        $stats = (array) $this->get('stats', []);
        if ($stats) {
            $html .= '<div class="d-flex flex-wrap gap-4 mt-3">';
            foreach ($stats as $s) {
                $html .= '<div class="text-center"><h5 class="mb-0">'.$this->escape($s['value'] ?? '').'</h5><small class="text-muted">'.$this->escape($s['label'] ?? '').'</small></div>';
            }
            $html .= '</div>';
        }
        $html .= '</div>';

        // Tabs
        $tabs = (array) $this->get('tabs', []);
        if ($tabs) {
            $html .= '<ul class="nav nav-tabs card-tabs px-3">';
            foreach ($tabs as $t) {
                $active = ! empty($t['active']) ? ' active' : '';
                $tHref = $this->safeUrl($t['href'] ?? '#', '#');
                $html .= '<li class="nav-item"><a class="nav-link'.$active.'" href="'.$this->escape($tHref).'"';
                if (! empty($t['toggle'])) {
                    $html .= ' data-bs-toggle="tab"';
                }
                $html .= '>'.$this->escape($t['label'] ?? '').'</a></li>';
            }
            $html .= '</ul>';
        }

        return $html.'</div>';
    }
}
