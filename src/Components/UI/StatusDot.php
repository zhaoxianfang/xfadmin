<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\UI;

use zxf\XfAdmin\Components\Component;

/**
 * 状态圆点（可选呼吸脉冲与文字标签）
 *
 * 用于表格状态列、服务健康度、在线状态等轻量语义展示，比整块 Badge 更省空间。
 *
 * XfAdmin::statusDot([
 *     'status' => 'success',   // primary|secondary|success|danger|warning|info|dark
 *     'label'  => '运行中',     // 可选文字标签
 *     'pulse'  => true,        // 是否显示呼吸光圈
 *     'size'   => 'md',        // sm|md|lg
 * ])
 */
class StatusDot extends Component
{
    protected function defaults(): array
    {
        return [
            'status' => 'success',
            'label' => '',
            'pulse' => false,
            'size' => 'md',
        ];
    }

    protected function html(): string
    {
        $status = $this->enum($this->get('status'), ['primary', 'secondary', 'success', 'danger', 'warning', 'info', 'dark'], 'success');
        $size = $this->enum($this->get('size'), ['sm', 'md', 'lg'], 'md');
        $label = $this->scalarOpt('label');
        $pulse = (bool) $this->get('pulse');

        $html = '<span'.$this->attrs([
            'class' => 'xf-status-indicator d-inline-flex align-items-center gap-2',
        ]).'>'
            .'<span class="xf-status-indicator-mark xf-status-indicator-'.$status.' xf-status-indicator-'.$size.($pulse ? ' is-pulse' : '').'" aria-hidden="true"></span>';

        if ($label !== '') {
            $html .= '<span class="xf-status-indicator-label">'.$this->escape($label).'</span>';
        }

        return $html.'</span>';
    }
}
