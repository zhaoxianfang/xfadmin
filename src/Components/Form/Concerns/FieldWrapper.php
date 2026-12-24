<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\Form\Concerns;

use zxf\XfAdmin\Support\Html;
use zxf\XfAdmin\XfAdmin;

/**
 * 表单字段通用包装：label / 帮助文本 / 校验反馈 / 外层间距
 *
 * 校验状态三级回退（保证「服务端校验 → 字段着色 → 错误文案」全链路自动联通）：
 *  1. state：调用方显式指定 valid / invalid（最高优先级）
 *  2. error：调用方显式传入错误文案（自动视为 invalid）
 *  3. 宿主框架校验解析器：name 存在时自动读取 XfAdmin::validationErrors()（无需任何手工接线）
 *
 * 之所以要在 trait 层统一处理，是为了让 13 个字段组件（Input/Select/Textarea/Editor/
 * Upload/Slider/DatePicker/...）零改动共享同一套语义，杜绝「有的字段回显错误、有的不回显」。
 */
trait FieldWrapper
{
    /**
     * field Defaults（protected实例方法）
     *
     * @return array result
     */
    protected function fieldDefaults(): array
    {
        return [
            'name' => null,
            'id' => null,
            'label' => null,
            'help' => null,
            'required' => false,
            'disabled' => false,
            'readonly' => false,
            'value' => null,
            'placeholder' => null,
            'wrapper' => 'mb-3',   // 外层 class；false 则不渲染外层
            'feedback' => null,     // ['valid' => '', 'invalid' => '']
            'state' => null,     // 'valid' | 'invalid' | null（显式校验着色，配合服务端回显）
            'error' => null,     // 显式错误文案（传值即视为 invalid，优先于校验解析器）
        ];
    }

    /**
     * 解析字段错误文案（explicit error > 宿主校验解析器 > feedback.invalid）
     *
     * @return array{text:string,source:string} source: explicit|resolver|feedback|none
     */
    protected function resolveFieldError(): array
    {
        // 显式指定 valid 时不再读取任何错误（避免「已通过校验」的字段被历史错误着色）
        if ($this->get('state') === 'valid') {
            return ['text' => '', 'source' => 'none'];
        }
        $explicit = $this->get('error');
        if (is_scalar($explicit) && trim((string) $explicit) !== '') {
            return ['text' => trim((string) $explicit), 'source' => 'explicit'];
        }
        $name = $this->stringOpt('name');
        if ($name !== '') {
            $message = XfAdmin::validationError($name);
            if ($message !== '') {
                return ['text' => $message, 'source' => 'resolver'];
            }
        }
        $feedback = $this->get('feedback');
        if (is_array($feedback) && isset($feedback['invalid']) && is_scalar($feedback['invalid']) && trim((string) $feedback['invalid']) !== '') {
            return ['text' => trim((string) $feedback['invalid']), 'source' => 'feedback'];
        }

        return ['text' => '', 'source' => 'none'];
    }

    /** 字段是否处于非法状态（state=invalid 或存在有效错误来源） */
    protected function isInvalidField(): bool
    {
        if ($this->get('state') === 'invalid') {
            return true;
        }

        return $this->resolveFieldError()['source'] !== 'none';
    }

    /** 字段是否处于合法状态（仅显式 state=valid） */
    protected function isValidField(): bool
    {
        return $this->get('state') === 'valid';
    }

    /** 控件校验状态 class（is-valid / is-invalid） */
    protected function controlStateClass(): string
    {
        if ($this->isInvalidField()) {
            return 'is-invalid';
        }

        return $this->isValidField() ? 'is-valid' : '';
    }

    /**
     * 无障碍接线：为控件生成 aria-describedby（指向 help / 反馈节点 id）
     * 屏幕阅读器在聚焦控件时可自动播报说明与错误。
     *
     * @param  string  $forId  控件 id
     * @return array result
     */
    protected function describeAttrs(string $forId): array
    {
        $ids = [];
        if ($this->get('help') !== null) {
            $ids[] = $forId.'-help';
        }
        if ($this->resolveFieldError()['text'] !== '') {
            $ids[] = $forId.'-invalid';
        }
        $feedback = $this->get('feedback');
        if (is_array($feedback) && isset($feedback['valid'])) {
            $ids[] = $forId.'-valid';
        }

        return $ids === [] ? [] : ['aria-describedby' => implode(' ', $ids)];
    }

    /**
     * 校验失败时输出 aria-invalid（无障碍语义）
     *
     * @return array result
     */
    protected function stateAria(): array
    {
        return $this->isInvalidField() ? ['aria-invalid' => 'true'] : [];
    }

    /**
     * 生成控件完整属性数组：合并校验状态 class + 无障碍接线（aria-describedby / aria-invalid）
     * 各字段组件在构建完基础属性（含自定义属性）后调用，统一接入 state/help/error 机制，
     * 避免每个组件重复拼接，保证校验着色与无障碍语义一致可用。
     *
     * @param  array  $attrs  已含 class 的属性数组（自定义属性已合并）
     * @param  string  $forId  控件 id（help / 反馈节点 id 前缀）
     * @return array result
     */
    protected function controlAttrs(array $attrs, string $forId): array
    {
        $attrs['class'] = Html::cls($attrs['class'] ?? '', $this->controlStateClass());

        return array_merge($attrs, $this->describeAttrs($forId), $this->stateAria());
    }

    /** 包装控件：label + control + help + feedback */
    protected function wrapField(string $control, string $forId): string
    {
        $label = '';
        if ($this->get('label') !== null) {
            $label = '<label for="'.$this->escape($forId).'" class="form-label">'.$this->escape($this->get('label'))
                .($this->get('required') ? ' <span class="text-danger">*</span>' : '')
                .'</label>';
        }
        $extra = '';
        $feedback = $this->get('feedback');
        if (is_array($feedback) && isset($feedback['valid'])) {
            $extra .= '<div class="valid-feedback" id="'.$this->escape($forId).'-valid">'.$this->escape($feedback['valid']).'</div>';
        }
        $error = $this->resolveFieldError();
        if ($error['text'] !== '') {
            // 服务端错误（explicit / resolver）需要立即可见：追加 d-block，
            // 否则 Bootstrap 的 .invalid-feedback 会因缺少触发态而长期隐藏（历史 bug）
            $visible = $error['source'] === 'feedback' ? '' : ' d-block';
            $extra .= '<div class="invalid-feedback'.$visible.'" id="'.$this->escape($forId).'-invalid">'.$this->escape($error['text']).'</div>';
        }
        if ($this->get('help') !== null) {
            // help 是「说明文本」槽位（与 feedback 同为纯文本语义），必须转义：
            // 帮助文案常来自数据库/语言包，raw() 会形成存储型 XSS 汇点
            $extra .= '<div class="form-text" id="'.$this->escape($forId).'-help">'.$this->escape($this->get('help')).'</div>';
        }
        $inner = $label.$control.$extra;

        $wrapper = $this->get('wrapper');
        if ($wrapper === false || $wrapper === null) {
            return $inner;
        }

        return '<div class="'.$this->escape($wrapper).'">'.$inner.'</div>';
    }
}
