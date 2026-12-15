<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Laravel;

use zxf\XfAdmin\Components\UI\Toast;
use zxf\XfAdmin\Support\Html;
use zxf\XfAdmin\XfAdmin;

/**
 * Blade 指令辅助函数（供 XfAdminServiceProvider 注册的三个指令调用）
 *
 * - toasts()      —— 把 session 闪烁消息 + 校验错误渲染为 Toast 组
 * - error()       —— 输出单个字段的校验错误（已转义）
 * - old()         —— 读取 old 输入（已转义）
 *
 * 设计原则：
 * - 所有输出经 Html::escape 转义，杜绝存储型 XSS；
 * - 不直接依赖 Laravel 的类型（用函数存在性守卫），ThinkPHP / 独立环境下降级安全；
 * - 组件渲染返回组件字符串（Toast 组件），保持与其它组件一致的 data-xf 契约。
 */
final class BladeHelpers
{
    /**
     * 闪烁消息键 → Toast 语义变体映射
     */
    private const FLASH_VARIANTS = [
        'status' => 'success',
        'success' => 'success',
        'error' => 'danger',
        'danger' => 'danger',
        'warning' => 'warning',
        'info' => 'info',
        'message' => 'info',
    ];

    /**
     * 渲染 session 闪烁消息 + 校验错误为 Toast
     *
     * 读取的 session 键（Laravel 惯用）：success / error / warning / info / status / message。
     * 同时若存在校验错误（session('errors') 且为空），也以 danger Toast 汇总展示。
     *
     * @return string 多个 Toast 的 HTML（无消息时返回空串）
     */
    public static function toasts(): string
    {
        $messages = self::pullFlashMessages();
        if ($messages === []) {
            return '';
        }

        $html = '';
        foreach ($messages as $variant => $text) {
            // Toast.body 是 raw 槽位，闪烁消息可能来自用户输入/重定向参数，必须先转义再传入
            $html .= (string) Toast::make([
                'body' => Html::escape($text),
                'variant' => $variant,
            ]);
        }

        return $html;
    }

    /**
     * 收集本次请求的闪烁消息；校验错误单独汇总成一条 danger 消息
     *
     * @return array<string, string> variant => 文案（同 variant 合并）
     */
    private static function pullFlashMessages(): array
    {
        if (! function_exists('session')) {
            return [];
        }
        try {
            $flash = [];
            foreach (self::FLASH_VARIANTS as $key => $variant) {
                $value = session($key);
                if ($value === null || $value === '' || ! is_scalar($value)) {
                    continue;
                }
                $text = trim((string) $value);
                if ($text === '') {
                    continue;
                }
                $flash[$variant] = isset($flash[$variant]) ? $flash[$variant].' '.$text : $text;
            }

            // 校验错误汇总（只取首条，避免多条塞满 Toast）
            $errors = session('errors');
            if (is_object($errors) && method_exists($errors, 'all')) {
                $all = $errors->all();
                if (is_array($all) && $all !== []) {
                    $first = trim((string) (is_scalar($all[0] ?? null) ? $all[0] : ''));
                    if ($first !== '') {
                        $flash['danger'] = isset($flash['danger']) ? $flash['danger'].' '.$first : $first;
                    }
                }
            }

            return $flash;
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * 输出单个字段的校验错误（已转义，不会二次包装）
     *
     * @param  string  $field  字段名
     * @param  string  $class  可选 class（默认 invalid-feedback）
     * @return string 错误文本；无错误返回空串
     */
    public static function error(string $field, string $class = 'invalid-feedback d-block'): string
    {
        $message = self::lookupError($field);
        if ($message === '') {
            return '';
        }
        $class = preg_replace('/[^a-zA-Z0-9 _-]/', '', $class) ?: 'invalid-feedback d-block';

        return '<div class="'.Html::escape($class).'">'.Html::escape($message).'</div>';
    }

    /**
     * 读取字段错误（优先 XfAdmin 校验解析器，其次 Laravel $errors）
     */
    private static function lookupError(string $field): string
    {
        // 1. 经 XfAdmin 校验解析器（Provider 已接入 session('errors')）
        $message = XfAdmin::validationError($field);
        if ($message !== '') {
            return $message;
        }
        // 2. 兜底：独立 Blade 场景下尝试 Laravel 的 $errors 分享变量
        $laravelErrors = $GLOBALS['errors'] ?? null;
        if (is_object($laravelErrors) && method_exists($laravelErrors, 'first')) {
            try {
                $first = $laravelErrors->first($field);
                if (is_string($first) && $first !== '') {
                    return $first;
                }
            } catch (\Throwable) {
                // 忽略
            }
        }

        return '';
    }

    /**
     * 读取 old 输入并转义输出
     *
     * @param  string  $field  字段名
     * @param  mixed  $default  默认值（old 不存在时使用）
     * @return string 已转义的文本（可直接用于 value="..." 或文本节点）
     */
    public static function old(string $field, mixed $default = ''): string
    {
        $value = $default;
        if (function_exists('old')) {
            try {
                $old = old($field, null);
                if ($old !== null) {
                    $value = $old;
                }
            } catch (\Throwable) {
                // 忽略
            }
        }

        return Html::escape($value);
    }
}
