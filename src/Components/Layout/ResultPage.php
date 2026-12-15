<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\Layout;

use zxf\XfAdmin\Components\Component;
use zxf\XfAdmin\Support\Html;

/**
 * 结果反馈页块（成功 / 失败 / 警告 / 信息 + 详情 + 操作按钮）
 *
 * 对标后台常见的「操作完成」结果页（提交成功、支付完成、404 之外的业务结果页），
 * 可作为 Page.content 内的主体块使用，或独立输出。
 *
 * XfAdmin::resultPage([
 *     'status'  => 'success',          // success | danger | warning | info
 *     'title'   => '提交成功',
 *     'subtitle'=> '我们已收到您的申请，将在 1-2 个工作日内处理。',
 *     'details' => [                   // 可选：键值对详情列表
 *         ['label' => '订单号', 'value' => 'ORD-20260101'],
 *         ['label' => '金额', 'value' => '¥ 199.00'],
 *     ],
 *     'actions' => [                   // 可选：操作按钮
 *         ['text' => '返回列表', 'url' => '/admin/orders', 'variant' => 'light'],
 *         ['text' => '查看详情', 'url' => '/admin/orders/1', 'variant' => 'primary'],
 *     ],
 * ])
 *
 * 所有文本经 escape() 转义；按钮 href 经 safeUrl() 白名单校验。
 */
class ResultPage extends Component
{
    /**
     * defaults（protected实例方法）
     *
     * @return array result
     */
    protected function defaults(): array
    {
        return [
            'status' => 'success',
            'title' => '',
            'subtitle' => '',
            'details' => [],
            'actions' => [],
            'extra' => null,    // 额外 HTML（调用方保证可信）
        ];
    }

    /**
     * html（protected实例方法）
     *
     * @return string result
     */
    protected function html(): string
    {
        $status = $this->enum($this->get('status'), ['success', 'danger', 'warning', 'info'], 'success');
        $icon = match ($status) {
            'danger' => 'ti ti-circle-x',
            'warning' => 'ti ti-alert-triangle',
            'info' => 'ti ti-info-circle',
            default => 'ti ti-circle-check',
        };

        $html = '<div'.$this->attrs(['class' => 'xf-result text-center py-4']).'>';
        $html .= '<div class="xf-result-icon d-inline-flex align-items-center justify-content-center rounded-circle bg-'.$status.'-subtle text-'.$status.' mb-3" style="width:72px;height:72px;">'
            .'<i class="'.$icon.' fs-1"></i></div>';

        $title = $this->stringOpt('title') ?: match ($status) {
            'danger' => '操作失败',
            'warning' => '请注意',
            'info' => '提示',
            default => '操作成功',
        };
        $html .= '<h3 class="fw-bold mb-1">'.$this->escape($title).'</h3>';

        $subtitle = $this->stringOpt('subtitle');
        if ($subtitle !== '') {
            $html .= '<p class="text-muted mb-3">'.$this->escape($subtitle).'</p>';
        }

        // 详情键值对
        $details = $this->arrayOpt('details');
        if ($details !== []) {
            $html .= '<div class="xf-result-details mx-auto text-start mb-3" style="max-width:480px;">'
                .'<dl class="row mb-0">';
            foreach ($details as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $html .= '<dt class="col-5 col-sm-4 text-muted">'.$this->escape($item['label'] ?? '').'</dt>'
                    .'<dd class="col-7 col-sm-8 mb-1">'.$this->escape($this->scalarText($item['value'] ?? '')).'</dd>';
            }
            $html .= '</dl></div>';
        }

        // 操作按钮
        $actions = $this->arrayOpt('actions');
        if ($actions !== []) {
            $html .= '<div class="xf-result-actions d-flex flex-wrap justify-content-center gap-2 mt-3">';
            foreach ($actions as $action) {
                if (! is_array($action)) {
                    continue;
                }
                $variant = $this->enum($action['variant'] ?? 'primary', self::ENUM_VARIANT, 'primary');
                $text = $this->escape(is_scalar($action['text'] ?? null) ? $action['text'] : '确定');
                $url = isset($action['url']) ? $this->safeUrl($action['url']) : '';
                if ($url !== '' && $url !== '#') {
                    $html .= '<a href="'.$this->escape($url).'" class="btn btn-'.$variant.'">'.$text.'</a>';
                } else {
                    $html .= '<button type="button" class="btn btn-'.$variant.'">'.$text.'</button>';
                }
            }
            $html .= '</div>';
        }

        $extra = $this->get('extra');
        if ($extra !== null && $extra !== '') {
            $html .= '<div class="mt-3">'.$this->raw($extra).'</div>';
        }

        return $html.'</div>';
    }
}
