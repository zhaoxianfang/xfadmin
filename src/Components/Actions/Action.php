<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\Actions;

use BadMethodCallException;
use Closure;
use zxf\XfAdmin\Components\UI\Button;
use zxf\XfAdmin\Support\Html;

/**
 * 统一动作抽象（对标 Filament Action / Backpack Button）
 *
 * 目标：把「一个操作」的所有维度（外观、目标、方法、确认、权限、可见性）
 * 收敛为一个可链式、可复用、可测试的对象，并且渲染永远走 Button 组件，
 * 从根上保证「按钮样式与主题、交互」在全包范围统一（不出现两套按钮 DOM）。
 *
 * 用法：
 *   Action::make('编辑')->icon('ti ti-edit')->variant('soft-primary')->url('/users/{id}/edit')
 *   Action::make('删除')->icon('ti ti-trash')->variant('soft-danger')
 *       ->post('/users/{id}')->confirm('确认删除该用户？')->authorize(fn () => $canDelete)
 *
 * 与 RowActions 的衔接：method 非 GET 时自动输出 data-xf-row-action / data-url /
 * data-method / data-confirm，由 xfadmin.js 的行操作 widget 统一接管（AJAX + toast + 重载表格）。
 */
class Action
{
    /** 动作配置 */
    protected array $options = [];

    /** 权限闭包（返回 false 时整体不渲染） */
    protected ?Closure $authorize = null;

    /** 可见性闭包/布尔 */
    protected mixed $visible = null;

    public function __construct(mixed $label = '', array $options = [])
    {
        // 误传数组/对象等非标量文案时回退空串（与组件层 scalarText 的容错策略一致）
        $label = is_scalar($label) ? (string) $label : '';
        $this->options = array_replace_recursive([
            'label' => $label,
            'variant' => 'primary',
            'size' => 'sm',
            'icon' => null,
            'icon_only' => false,
            'soft' => false,
            'outline' => false,
            'ghost' => false,
            'href' => null,
            'method' => null,       // 非 GET 时输出行操作声明
            'confirm' => null,
            'target' => null,
            'disabled' => false,
            'attributes' => [],
            'title' => null,
        ], $options);
    }

    /** 工厂：Action::make('编辑') */
    public static function make(mixed $label = '', array $options = []): static
    {
        return new static($label, $options);
    }

    /**
     * 链式设置（未定义方法即视为配置键）
     *
     * @throws BadMethodCallException 配置键不存在时抛出
     */
    public function __call(string $method, array $arguments): mixed
    {
        if (! array_key_exists($method, $this->options)) {
            throw new BadMethodCallException(sprintf(
                'XfAdmin 动作不存在配置键 [%s]，可用键：%s',
                $method,
                implode(', ', array_keys($this->options))
            ));
        }
        if ($arguments === []) {
            return $this->options[$method];
        }
        $this->options[$method] = $arguments[0];

        return $this;
    }

    /** 图标（Tabler 类名） */
    public function icon(string $icon): static
    {
        $this->options['icon'] = $icon;

        return $this;
    }

    /** 语义变体（primary/success/danger 等，或 outline / soft / ghost 前缀变体） */
    public function variant(string $variant): static
    {
        $this->options['variant'] = $variant;

        return $this;
    }

    /** GET 跳转地址（支持 {字段} 占位，由列/行渲染时替换） */
    public function url(string $url): static
    {
        $this->options['href'] = $url;
        $this->options['method'] = 'GET';

        return $this;
    }

    /** POST 提交（交由 RowActions 接管，默认带确认语） */
    public function post(string $url, ?string $confirm = null): static
    {
        $this->options['href'] = $url;
        $this->options['method'] = 'POST';
        if ($confirm !== null) {
            $this->options['confirm'] = $confirm;
        }

        return $this;
    }

    /** 指定 HTTP 方法（PUT/PATCH/DELETE） */
    public function method(string $method): static
    {
        $this->options['method'] = strtoupper($method);

        return $this;
    }

    /** 二次确认文案 */
    public function confirm(string $message): static
    {
        $this->options['confirm'] = $message;

        return $this;
    }

    /** 权限判定（闭包返回 false 时不渲染，对标 Filament 的 authorize） */
    public function authorize(?Closure $callback): static
    {
        $this->authorize = $callback;

        return $this;
    }

    /** 可见性（布尔或闭包惰性求值） */
    public function visible(bool|Closure $visible = true): static
    {
        $this->visible = $visible;

        return $this;
    }

    /** 是否应渲染（综合 visible + authorize） */
    public function shouldRender(): bool
    {
        if ($this->visible !== null) {
            $visible = $this->visible instanceof Closure ? (bool) ($this->visible)() : $this->visible;
            if (! $visible) {
                return false;
            }
        }
        if ($this->authorize !== null && ! (bool) ($this->authorize)()) {
            return false;
        }

        return true;
    }

    /** 统一读取配置键（与具名 setter 同名时避免 __call 冲突，如 method/icon） */
    public function get(string $key, mixed $default = null): mixed
    {
        return array_key_exists($key, $this->options) ? $this->options[$key] : $default;
    }

    /** 转为 Button 组件配置（样式统一来源） */
    public function toArray(): array
    {
        $config = [
            'text' => (string) ($this->options['label'] ?? ''),
            'variant' => (string) $this->options['variant'],
            'size' => $this->options['size'],
            'icon' => $this->options['icon'],
            'icon_only' => (bool) $this->options['icon_only'],
            'soft' => (bool) $this->options['soft'],
            'outline' => (bool) $this->options['outline'],
            'ghost' => (bool) $this->options['ghost'],
            'disabled' => (bool) $this->options['disabled'],
            'title' => $this->options['title'],
        ];
        $href = $this->options['href'];
        $method = strtoupper((string) ($this->options['method'] ?? 'GET'));
        if ($href === null) {
            return $config;
        }
        $config['href'] = (string) $href;
        // 非 GET：Button 渲染为 <a> 会违背语义，改为无 href 的 <button> 并追加行操作属性
        if ($method !== 'GET') {
            unset($config['href']);
        }

        return $config;
    }

    /** 渲染（权限/可见性不通过时返回空串） */
    public function render(): string
    {
        if (! $this->shouldRender()) {
            return '';
        }
        $config = $this->toArray();
        $button = Button::make($config);

        $href = $this->options['href'];
        $method = strtoupper((string) ($this->options['method'] ?? 'GET'));
        $extra = (array) $this->options['attributes'];

        if ($href !== null && $method !== 'GET') {
            $confirm = $this->options['confirm'];
            $extra['data-xf-row-action'] = '';
            $extra['data-url'] = (string) $href;
            $extra['data-method'] = $method;
            $extra['data-label'] = (string) ($this->options['label'] ?? '');
            if (is_string($confirm) && $confirm !== '') {
                $extra['data-confirm'] = $confirm;
            }
            // 非 GET 动作默认为危险/变更操作：禁用链接语义，交给 JS 接管
            $extra['type'] = 'button';
        }
        if ($this->options['target'] !== null) {
            $extra['target'] = (string) $this->options['target'];
            $extra['rel'] = 'noopener noreferrer';
        }
        if ($extra !== []) {
            $button->attr($extra);
        }

        return $button->render();
    }

    public function __toString(): string
    {
        return $this->render();
    }
}
