<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\UI;

use zxf\XfAdmin\Components\Component;
use zxf\XfAdmin\Support\Html;

/**
 * 无缝滚动公告条（纯 CSS 动画，鼠标悬停自动暂停）
 *
 * 用于运营公告、跑马灯通知、长文本标题：内容超宽时横向滚动，内容未超宽时
 * 按 speed 计算的时长会把「停顿」拉得很长，故内容较短时自动降速到静止（见 CSS 说明）。
 *
 * XfAdmin::marquee([
 *     'text'  => '系统将于今晚 23:00 进行维护，预计 30 分钟，请提前保存工作。',
 *     'icon'  => 'ti ti-speakerphone',  // 左侧固定图标（可选）
 *     'variant' => 'warning',           // 主题色（决定图标与边框颜色）
 *     'speed' => 'normal',              // slow | normal | fast
 *     'pause_on_hover' => true,         // 悬停暂停（读屏/精细阅读友好）
 *     'closable' => false,              // 是否显示右侧关闭按钮（纯 CSS 无法真正关闭，需配合 JS）
 *     'href'  => null,                  // 整条可点击跳转
 * ])
 *
 * 无障碍：滚动文本对读屏不友好，故容器 role="marquee" 已废弃不用，
 * 改为 aria-live="off" 的普通区块 + 首屏完整文案，读屏用户可正常朗读一次。
 */
class Marquee extends Component
{
    /** 速度白名单 → CSS 自定义属性时长 */
    private const SPEEDS = ['slow' => '38s', 'normal' => '22s', 'fast' => '12s'];

    /**
     * defaults（protected实例方法）
     *
     * @return array result
     */
    protected function defaults(): array
    {
        return [
            'text' => '',
            'icon' => 'ti ti-speakerphone',
            'variant' => 'warning',
            'speed' => 'normal',
            'pause_on_hover' => true,
            'closable' => false,
            'href' => null,
            'label' => '公告',   // 左侧图标前的文字标签（可空）
        ];
    }

    /**
     * html（protected实例方法）
     *
     * @return string result
     */
    protected function html(): string
    {
        $text = $this->stringOpt('text');
        if ($text === '') {
            return '';
        }

        $variant = $this->enum($this->get('variant'), self::ENUM_VARIANT, 'warning');
        $speed = $this->enum($this->get('speed'), array_keys(self::SPEEDS), 'normal');
        $duration = self::SPEEDS[$speed];
        $icon = $this->iconClass($this->get('icon'));

        $class = Html::cls('xf-marquee', 'is-'.$variant, [
            'is-pausable' => (bool) $this->get('pause_on_hover'),
        ]);

        $html = '<div'.$this->attrs([
            'class' => $class,
            'style' => '--xf-marquee-duration:'.$duration,
        ]).'>';

        // 左侧固定区：图标 + 可选标签（不参与滚动，公告多了也不会被滚走）
        if ($icon !== '' || $this->stringOpt('label') !== '') {
            $html .= '<span class="xf-marquee-head">';
            if ($icon !== '') {
                $html .= '<i class="'.$this->escape($icon).'" aria-hidden="true"></i>';
            }
            if ($this->stringOpt('label') !== '') {
                $html .= '<span class="xf-marquee-label">'.$this->escape($this->stringOpt('label')).'</span>';
            }
            $html .= '</span>';
        }

        // 滚动区：输出两份相同内容，第一份滚出视口时第二份正好接上，形成无缝循环
        $html .= '<span class="xf-marquee-viewport">';
        $html .= '<span class="xf-marquee-track" aria-hidden="false">';
        $content = $this->escape($text);
        $html .= '<span class="xf-marquee-item">'.$content.'</span>';
        $html .= '<span class="xf-marquee-item" aria-hidden="true">'.$content.'</span>';
        $html .= '</span></span>';

        // 整条可点击：用 CSS 绝对定位的覆盖链接，避免把滚动内容包进 <a> 后破坏动画
        $href = $this->safeUrl($this->get('href'), '');
        if ($href !== '') {
            $html .= '<a class="xf-marquee-link" href="'.$this->escape($href).'"'
                .' aria-label="'.$this->escape(mb_substr($text, 0, 40, 'UTF-8')).'"></a>';
        }

        return $html.'</div>';
    }
}
