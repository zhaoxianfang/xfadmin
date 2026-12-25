<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\Layout;

use zxf\XfAdmin\XfAdmin;

/**
 * 错误页（404 / 500 / 503 …）
 *
 * echo XfAdmin::errorPage([
 *     'code'    => 404,
 *     'heading' => '页面不存在',
 *     'message' => '您访问的页面不存在或已被移动。',
 *     'home_url'=> '/',
 * ]);
 */
class ErrorPage extends AuthPage
{
    /**
     * defaults（protected实例方法）
     *
     * @return array result
     */
    protected function defaults(): array
    {
        return array_replace(parent::defaults(), [
            'code' => 404,
            'image' => null,      // 默认取包内 images/svg/{code}.svg
            'heading' => 'Page Not Found',
            'message' => '',
            'home_url' => '/',
            'home_text' => '返回首页',
        ]);
    }

    /**
     * html（protected实例方法）
     *
     * @return string result
     */
    protected function html(): string
    {
        // code 会被拼进包内 SVG 路径 images/svg/{$code}.svg，必须仅允许纯数字状态码；
        // 非法值（含路径穿越/属性注入载荷）一律回落 404。
        $rawCode = $this->get('code');
        $code = (is_int($rawCode) || (is_string($rawCode) && ctype_digit($rawCode))) ? (string) $rawCode : '404';
        $image = $this->get('image');
        if ($image === null) {
            // 仅当包内确实提供对应插画时才引用，避免破图（支持任意错误码全量演示）
            $svgFile = dirname(__DIR__, 3).'/resources/assets/images/svg/'.$code.'.svg';
            $image = @is_file($svgFile)
                ? XfAdmin::assets()->url('images/svg/'.$code.'.svg')
                : null;
        }
        if ($image) {
            // safeUrl 兜底：非法协议（javascript: 等）回落默认值 ''，避免 XSS
            $visual = '<img src="'.$this->escape($this->safeUrl($image, '')).'" alt="'.$this->escape($code).'" class="img-fluid">';
        } else {
            // 无插画资源时降级为「大号状态码 + 图标」，避免破图
            $visual = '<div class="xf-error-code display-1 fw-bold text-primary">'.$this->escape($code).'</div>';
        }
        $heading = $this->scalarText($this->get('heading'));
        $homeUrl = $this->safeUrl($this->get('home_url'));
        $content = '<div class="p-2 text-center">'
            .$visual
            .($this->get('message') !== '' ? '<p class="text-muted mb-0">'.$this->escape($this->get('message')).'</p>' : '')
            .'<div class="mt-3"><a class="btn btn-primary rounded-pill px-4" href="'.$this->escape($homeUrl).'">'
            .'<i class="ti ti-arrow-left me-1"></i>'.$this->escape($this->get('home_text')).'</a></div>'
            .'</div>';

        // 错误页语义与认证页完全隔离：复用 AuthPage 的排版骨架，但不继承
        // sign-in 的默认副标题、底部注册/登录链接，并让品牌回跳 home_url。
        $this->set('content', $content);
        $this->set('type', 'error');
        $this->set('heading', $code);
        $this->set('subheading', $heading);
        $this->set('below', false);
        $this->set('footerLinks', []);
        $brand = (array) $this->get('brand', []);
        $brand['url'] = $homeUrl;
        $this->set('brand', $brand);
        if (! $this->get('title')) {
            $this->set('title', $code.' - '.$heading);
        }

        return parent::html();
    }

    /**
     * 错误页 base 布局：跳过认证页的 Welcome 标题块，
     * 只保留「品牌 → 状态码/说明/插画/返回按钮 → 版权」，避免重复状态码与文案。
     */
    protected function docBase(string $type): string
    {
        $brand = $this->brandBlock('text-center');
        $form = $this->renderForm($type, false);
        $copy = $this->copyrightBlock();

        $body = '<div class="auth-box overflow-hidden align-items-center d-flex">'."\n"
            .'  <div class="container">'."\n"
            .'    <div class="row justify-content-center">'."\n"
            .'      <div class="col-xxl-4 col-md-6 col-sm-8">'."\n"
            .$brand."\n"
            .$form."\n"
            .$copy."\n"
            .'      </div>'."\n"
            .'    </div>'."\n"
            .'  </div>'."\n"
            .'</div>';

        return $this->document($body);
    }
}
