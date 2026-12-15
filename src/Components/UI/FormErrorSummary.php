<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\UI;

use zxf\XfAdmin\Components\Component;
use zxf\XfAdmin\Support\Html;
use zxf\XfAdmin\XfAdmin;

/**
 * 表单校验错误汇总（对应 Laravel `@if ($errors->any())` 场景）
 *
 * 把提交失败后的字段错误集中展示在表单顶部，提升可用性与可访问性（role=alert）。
 * 错误来源二选一：
 *  - 显式传入 `errors`：['email' => ['邮箱格式不正确'], 'name' => '姓名为必填']；
 *  - 不传时自动从 XfAdmin 校验解析器读取（Laravel Provider 已接入 session('errors')），
 *    通过 `fields` 指定要汇总的字段名列表。
 *
 * XfAdmin::formErrorSummary([
 *     'title'  => '请修正以下错误',          // 可选标题（null 时用默认文案）
 *     'errors' => ['email' => ['邮箱格式不正确']],  // 显式错误（键为字段名）
 *     'fields' => ['email', 'name'],         // 未传 errors 时，从校验解析器读取的字段
 *     'variant' => 'danger',
 * ])
 *
 * 注意：所有错误文案均经 escape() 转义，杜绝存储型 XSS。
 */
class FormErrorSummary extends Component
{
    /**
     * defaults（protected实例方法）
     *
     * @return array result
     */
    protected function defaults(): array
    {
        return [
            'title' => null,
            'errors' => null,          // 显式错误映射：field => string|array；null 时读校验解析器
            'fields' => [],            // 未传 errors 时依次读取的字段名
            'variant' => 'danger',
            'icon' => 'ti ti-alert-triangle',
            'dismissible' => false,
        ];
    }

    /**
     * html（protected实例方法）
     *
     * @return string result
     */
    protected function html(): string
    {
        $entries = $this->collectErrors();
        if ($entries === []) {
            return '';
        }

        $variant = $this->enum($this->get('variant'), self::ENUM_VARIANT, 'danger');
        $title = $this->stringOpt('title') ?: '请修正以下错误';
        $icon = $this->iconClass($this->get('icon'), 'ti ti-alert-triangle');

        $class = Html::cls('alert', 'alert-'.$variant, [
            'alert-dismissible fade show' => (bool) $this->get('dismissible'),
        ]);

        $html = '<div'.$this->attrs(['class' => $class, 'role' => 'alert']).'>'
            .'<div class="d-flex align-items-start gap-2">'
            .($icon !== '' ? '<i class="'.$this->escape($icon).' fs-20 lh-1 mt-1"></i>' : '')
            .'<div class="flex-grow-1">'
            .'<h6 class="alert-heading mb-2">'.$this->escape($title).'</h6>'
            .'<ul class="mb-0 ps-3">';
        foreach ($entries as $field => $messages) {
            foreach ($messages as $message) {
                $html .= '<li>'.($field !== '' ? '<strong>'.$this->escape($field).'：</strong>' : '')
                    .$this->escape($message).'</li>';
            }
        }
        $html .= '</ul></div>';
        if ($this->get('dismissible')) {
            $html .= '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>';
        }

        return $html.'</div></div>';
    }

    /**
     * 收集并规范化错误映射：field => [message, ...]（过滤空值与非字符串）
     *
     * @return array<string, array<int, string>>
     */
    protected function collectErrors(): array
    {
        $raw = $this->get('errors');
        $entries = [];

        if (is_array($raw)) {
            foreach ($raw as $field => $messages) {
                $list = $this->normalizeMessages($messages);
                if ($list !== []) {
                    $entries[(string) $field] = $list;
                }
            }

            return $entries;
        }

        // 未显式传 errors：按 fields 从 XfAdmin 校验解析器读取
        $fields = $this->arrayOpt('fields');
        foreach ($fields as $field) {
            if (! is_string($field) || $field === '') {
                continue;
            }
            $list = XfAdmin::validationErrors($field);
            if ($list !== []) {
                $entries[$field] = $list;
            }
        }

        return $entries;
    }

    /**
     * 将单个字段的消息（字符串或数组）规范化为字符串数组
     *
     * @return array<int, string>
     */
    protected function normalizeMessages(mixed $messages): array
    {
        if (is_string($messages)) {
            $messages = [$messages];
        }
        if (! is_array($messages)) {
            return [];
        }
        $result = [];
        foreach ($messages as $message) {
            if (is_scalar($message)) {
                $text = trim((string) $message);
                if ($text !== '') {
                    $result[] = $text;
                }
            }
        }

        return $result;
    }
}
