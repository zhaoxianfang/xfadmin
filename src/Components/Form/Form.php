<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\Form;

use zxf\XfAdmin\Components\Component;
use zxf\XfAdmin\Components\Concerns\HasSchema;
use zxf\XfAdmin\Support\Html;
use zxf\XfAdmin\XfAdmin;

/**
 * 表单容器（支持浏览器原生校验样式 / AJAX 提交 / 行内布局）
 *
 * XfAdmin::form([
 *     'action'  => '/users',
 *     'method'  => 'POST',
 *     'validation' => true,      // Bootstrap 客户端校验（needs-validation）
 *     'ajax'    => true,         // xfadmin.js 接管提交，触发 xf.form.success/error 事件
 *     'layout'  => 'vertical',   // 布局：vertical 纵向（默认）| horizontal 标签左置 | inline 行内
 *     'label_width' => 180,      // horizontal 布局的标签列宽（px）
 *     'fields'  => [ Input、Select、Check ... 组件或 HTML 的数组 ],
 *     'buttons' => '<button class="btn btn-primary" type="submit">提交</button>',
 *     'csrf'    => true,   // true（默认，自动注入 _token）/ false（不注入）/ [name=>value]（自定义隐藏域）
 * ])
 */
class Form extends Component
{
    // 组合能力：->schema([...]) / ->add($field) 与 fields 数组等价，二者按顺序合并
    use HasSchema;

    /**
     * 汇总字段集合（fields 数组 + ->schema()/->add() 累积，保持声明顺序）
     *
     * @return array<int,mixed>
     */
    protected function collectFields(): array
    {
        $fields = (array) $this->get('fields', []);
        foreach ($this->children() as $child) {
            $fields[] = $child;
        }

        return $fields;
    }

    /**
     * defaults（protected实例方法）
     *
     * @return array result
     */
    protected function defaults(): array
    {
        return [
            'action' => '',
            'method' => 'POST',
            'enctype' => null,
            'validation' => false,
            'ajax' => false,   // true：标记 data-xf-remote，由 JS 拦截为 AJAX 提交（含文件 FormData / CSRF / 统一响应）
            'remote' => false,    // 兼容别名（= ajax），保留旧调用方式
            'redirect' => '',       // AJAX 成功且后端未返回 url 时前端兜底跳转地址（整页）
            'reset' => false,    // AJAX 成功后是否重置表单（默认 false；与 reload 二选一）
            'reload' => true,     // AJAX 成功且无 url/redirect 时是否刷新当前页（false=仅 toast）
            'inline' => false,     // 兼容旧写法（等价 layout=inline）
            'layout' => null,      // vertical | horizontal | inline（form-layouts.html）
            'label_width' => 180,       // horizontal 布局标签列宽（px）
            'fields' => [],
            'content' => null,
            'buttons' => null,
            // true（默认）：自动注入 _token；false：不注入；[name=>value]：自定义隐藏域
            // 注意：默认值必须为 true，否则 html() 中 get('csrf', true) 的兜底永远不生效
            'csrf' => true,
        ];
    }

    /**
     * html（protected实例方法）
     *
     * @return string result
     */
    protected function html(): string
    {
        $method = strtoupper($this->stringOpt('method', 'POST'));
        $formMethod = in_array($method, ['GET', 'POST'], true) ? $method : 'POST';

        // 布局解析：layout 优先，兼容旧的 inline=true 写法
        $layout = $this->stringOpt('layout', $this->get('inline') ? 'inline' : 'vertical');

        $attrs = [
            'action' => $this->safeUrl($this->get('action')),
            'method' => $formMethod,
            'class' => Html::cls([
                'needs-validation' => $this->get('validation'),
                'row row-cols-lg-auto g-3 align-items-center' => $layout === 'inline',
                // horizontal：标签左置两栏排版（CSS Grid 实现，见 xfadmin.css .xf-form-horizontal）
                'xf-form-horizontal' => $layout === 'horizontal',
            ]),
            'novalidate' => (bool) $this->get('validation'),
            'enctype' => $this->get('enctype'),
        ];
        if ($layout === 'horizontal') {
            $attrs['style'] = '--xf-label-width:'.$this->intOpt('label_width', 180).'px';
        }
        if ($this->get('ajax') || $this->get('remote')) {
            // 远程表单：交由前端 XFAdmin.bindRemoteForms 全局托管（拦截提交 -> AJAX -> 成功刷新/关闭、失败回填）
            $attrs['data-xf-remote'] = '';
            // 成功行为契约：reload / reset / redirect 三选一（优先级 url > redirect > reload > reset）
            $attrs['data-xf-reload'] = $this->get('reload') ? '1' : '0';
            if ($redirect = $this->stringOpt('redirect')) {
                $attrs['data-xf-redirect'] = $redirect;
            }
            if ($this->get('reset')) {
                $attrs['data-xf-reset'] = '1';
            }
            // 含文件上传时（或显式声明 file=true），自动切换为 multipart 编码，让前端用 FormData 收集文件
            $hasFile = $this->get('file') || $this->get('enctype') === 'multipart/form-data';
            if (! $hasFile) {
                foreach ($this->collectFields() as $field) {
                    // 兼容单引号/无引号/多余空格的写法：<input type=file>、type='file'、type = "file"
                    if (is_string($field) && preg_match('/type\s*=\s*["\']?file/i', $field) === 1) {
                        $hasFile = true;
                        break;
                    }
                }
            }
            if ($hasFile) {
                $attrs['enctype'] = 'multipart/form-data';
                $attrs['data-xf-has-file'] = '';
            }
        }
        $html = '<form'.$this->attrs($attrs).'>';

        // 隐藏域（CSRF / 方法伪装）
        $csrf = $this->get('csrf', true);
        if ($csrf === true) {
            // 自动注入框架 CSRF 令牌（宿主框架通过 XfAdmin::setCsrfResolver 注册）
            $html .= '<input type="hidden" name="_token" value="'.$this->escape(XfAdmin::csrfToken()).'">';
        } elseif (is_array($csrf) && $csrf !== []) {
            foreach ($csrf as $name => $value) {
                $html .= '<input type="hidden" name="'.$this->escape($name).'" value="'.$this->escape($value).'">';
            }
        }
        // csrf === false 时不输出任何令牌隐藏域
        if (! in_array($method, ['GET', 'POST'], true)) {
            $html .= '<input type="hidden" name="_method" value="'.$this->escape($method).'">';
        }
        // 字段渲染：统一走 HasSchema 的递归解析（组件实例 / 闭包 / 数组配置 / HTML 字符串混排），
        // 不额外包裹容器（字段自身已带 wrapper 间距），避免出现双重间距
        foreach ($this->collectFields() as $field) {
            $html .= $this->resolveSchemaChild($field);
        }
        $html .= $this->resolveSchemaChild($this->get('content'));

        if ($this->get('buttons') !== null) {
            $html .= '<div class="d-flex gap-2">'.$this->raw($this->get('buttons')).'</div>';
        }

        return $html.'</form>';
    }
}
