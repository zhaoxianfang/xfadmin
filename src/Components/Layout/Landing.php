<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\Layout;

use zxf\XfAdmin\Components\Component;
use zxf\XfAdmin\XfAdmin;

/**
 * 营销落地页（landing.html）—— 返回完整独立页面（Page）
 *
 * return XfAdmin::landing([
 *     'brand'   => 'XfAdmin',
 *     'nav'     => [['text'=>'功能','url'=>'#features'],['text'=>'价格','url'=>'#pricing']],
 *     'hero'    => ['title'=>'…','subtitle'=>'…','primary'=>'立即体验','secondary'=>'查看文档','image'=>'gallery/1.jpg'],
 *     'stats'   => [['value'=>'100+','label'=>'组件'}, ...],
 *     'features'=> [['icon'=>'ti ti-bolt','title'=>'…','text'=>'…']],
 *     'pricing' => [['title'=>'专业版','price'=>'$99','features'=>[...],'highlight'=>true,'button'=>'选择']],
 *     'testimonials' => [['name'=>'张三','role'=>'CTO','avatar'=>'users/user-1.jpg','text'=>'…']],
 *     'brand_url' => '/',                   // 品牌跳转地址
 *     'cta_text' => '免费开始', 'cta_url' => '/register',
 *     'search' => false,                    // 页头搜索框（复用 xf:topbar-search 契约）
 *     'search_action' => null, 'search_name' => 'search',
 *     'user' => ['name'=>'张三','role'=>'管理员','avatar'=>'users/user-2.jpg','items'=>[['text'=>'退出','url'=>'/logout']]],
 *     'footer'  => ['text'=>'© 2026 …','links'=>[['label'=>'关于','url'=>'#']]],
 * ])
 */
class Landing extends Component
{
    /**
     * defaults（protected实例方法）
     *
     * @return array result
     */
    protected function defaults(): array
    {
        return [
            'brand' => 'XfAdmin',
            'brand_url' => null,
            'nav' => [],
            'cta_text' => '免费开始',
            'cta_url' => null,
            'search' => false,
            'search_action' => null,
            'search_name' => 'search',
            'search_method' => 'get',
            'search_placeholder' => '搜索...',
            'search_hotkey' => 'Ctrl+K',
            'user' => false,
            'hero' => [],
            'stats' => [],
            'features' => [],
            'pricing' => [],
            'testimonials' => [],
            'footer' => [],
        ];
    }

    /**
     * html（protected实例方法）
     *
     * @return string result
     */
    protected function html(): string
    {
        $brand = $this->get('brand');
        $hero = (array) $this->get('hero', []);

        $html = $this->renderHeader();
        $html .= $this->hero();
        $html .= $this->stats();
        $html .= $this->features();
        $html .= $this->pricing();
        $html .= $this->testimonials();
        $html .= $this->cta();
        $html .= $this->footer();

        return (string) XfAdmin::page([
            'title' => $hero['title'] ?? $brand,
            'menu' => [],
            'sidenav' => false,
            'topbar' => false,
            'footer' => false,
            'container' => '',
            'customizer' => false,
            'body_class' => 'landing-page',
            'content' => $html,
        ]);
    }

    /**
     * 落地页顶栏：品牌、响应式导航、可选搜索与用户卡片、CTA 按钮
     */
    private function renderHeader(): string
    {
        $brandUrl = $this->get('brand_url');
        $brandHref = $this->escape($this->safeUrl(is_scalar($brandUrl) && $brandUrl !== '' ? $brandUrl : '/'));
        $navId = $this->resolveId('xf-landing-nav').'-collapse';
        $navHtml = '';
        foreach ($this->arrayOpt('nav') as $item) {
            $item = (array) $item;
            $label = $item['label'] ?? $item['text'] ?? '';
            $navHtml .= '<li class="nav-item"><a href="'.$this->escape($this->safeUrl($item['url'] ?? '#')).'" class="nav-link">'.$this->text($label).'</a></li>';
        }
        $ctaUrl = $this->get('cta_url');
        $ctaHref = $this->escape($this->safeUrl(is_scalar($ctaUrl) && $ctaUrl !== '' ? $ctaUrl : '#'));
        $ctaText = $this->text($this->stringOpt('cta_text', '免费开始'));

        $html = '<header class="landing-header"><nav class="container navbar navbar-expand-md py-3" aria-label="主导航">'
            .'<a href="'.$brandHref.'" class="navbar-brand fw-bold fs-4 text-primary">'
            .'<i class="ti ti-layout-dashboard me-1" aria-hidden="true"></i>'.$this->text($this->get('brand')).'</a>'
            .'<button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#'.$this->escape($navId).'"'
            .' aria-controls="'.$this->escape($navId).'" aria-expanded="false" aria-label="切换导航菜单">'
            .'<span class="navbar-toggler-icon"></span></button>'
            .'<div class="collapse navbar-collapse" id="'.$this->escape($navId).'">';
        if ($navHtml !== '') {
            $html .= '<ul class="navbar-nav ms-md-4">'.$navHtml.'</ul>';
        }
        $html .= '<div class="d-flex align-items-center gap-2 ms-md-auto">'
            .$this->renderUserCard()
            .$this->renderSearchBox()
            .'<a href="'.$ctaHref.'" class="btn btn-primary btn-sm">'.$ctaText.'</a>'
            .'</div></div></nav></header>';

        return $html;
    }

    /**
     * 落地页顶栏搜索（复用 data-xf-topbar-search 与 Ctrl+K 全局契约）
     */
    private function renderSearchBox(): string
    {
        if (! $this->get('search')) {
            return '';
        }
        $baseId = $this->resolveId('xf-landing').'-search';
        $action = $this->get('search_action');
        $actionAttr = is_scalar($action) && $action !== ''
            ? ' action="'.$this->escape($this->safeUrl((string) $action)).'" method="'.($this->stringOpt('search_method', 'get') === 'post' ? 'post' : 'get').'"'
            : '';
        $name = $this->escape($this->stringOpt('search_name', 'search'));
        $ph = $this->escape($this->stringOpt('search_placeholder', '搜索...'));
        $hotkey = $this->stringOpt('search_hotkey');

        return '<form class="app-search" role="search"'.$actionAttr.' data-xf-topbar-search>'
            .'<input type="search" id="'.$this->escape($baseId).'" class="form-control form-control-sm topbar-search"'
            .' name="'.$name.'" placeholder="'.$ph.'" aria-label="'.$ph.'" autocomplete="off"'
            .($hotkey !== '' ? ' data-xf-search-hotkey="'.$this->escape($hotkey).'"' : '').'>'
            .'<button type="submit" class="btn btn-link app-search-icon text-muted p-0 border-0 bg-transparent" aria-label="提交搜索">'
            .'<i class="ti ti-search" aria-hidden="true"></i></button></form>';
    }

    /**
     * 落地页用户卡片（与 Topbar / TopNav 用户菜单样式与交互同源）
     */
    private function renderUserCard(): string
    {
        $user = $this->get('user');
        if (! $user) {
            return '';
        }
        $user = (array) $user;
        $name = $this->scalarText($user['name'] ?? '');
        $avatar = $this->escape($this->img($user['avatar'] ?? 'users/user-2.jpg'));
        $menuId = $this->resolveId('xf-landing').'-user-menu';

        $html = '<div class="dropdown"><button class="btn btn-sm p-0 border-0 bg-transparent dropdown-toggle" type="button"'
            .' data-bs-toggle="dropdown" data-bs-offset="0,12" aria-haspopup="menu" aria-expanded="false"'
            .' aria-label="'.($name !== '' ? $this->escape('用户菜单：'.$name) : '用户菜单').'">'
            .'<img src="'.$avatar.'" width="32" class="rounded-circle" alt="'.($name !== '' ? $this->escape($name) : '用户头像').'"></button>'
            .'<div class="dropdown-menu dropdown-menu-end" id="'.$this->escape($menuId).'">'
            .'<div class="dropdown-header bg-primary-subtle rounded-top"><div class="d-flex align-items-center">'
            .'<img src="'.$avatar.'" class="rounded-circle avatar-md me-2" alt="">'
            .'<div class="flex-grow-1 overflow-hidden"><h6 class="mb-0 text-truncate">'.$this->text($name).'</h6>'
            .'<span class="fs-xs text-muted text-truncate d-block">'.$this->text($user['role'] ?? '').'</span></div></div></div>';
        foreach ($this->arrayOpt('user')['items'] ?? [] as $item) {
            $item = (array) $item;
            $icon = $this->iconClass($item['icon'] ?? '');
            $html .= '<a href="'.$this->escape($this->safeUrl($item['url'] ?? '#')).'" class="dropdown-item">'
                .($icon !== '' ? '<i class="'.$this->escape($icon).' me-2" aria-hidden="true"></i>' : '')
                .$this->text($item['text'] ?? $item['label'] ?? '').'</a>';
        }
        $html .= '</div></div>';

        return $html;
    }

    /**
     * hero（private实例方法）
     *
     * @return string result
     */
    private function hero(): string
    {
        $h = (array) $this->get('hero', []);
        if (empty($h)) {
            return '';
        }
        $img = ! empty($h['image']) ? $this->img($h['image']) : '';

        return '<section class="landing-hero"><div class="container"><div class="row align-items-center g-4">'
            .'<div class="col-lg-6"><h1 class="display-4 fw-bold mb-3">'.$this->escape($h['title'] ?? '').'</h1>'
            .'<p class="lead text-muted mb-4">'.$this->escape($h['subtitle'] ?? '').'</p>'
            .'<div class="d-flex gap-2"><a href="#" class="btn btn-primary btn-lg">'.$this->escape($h['primary'] ?? '立即体验').'</a>'
            .'<a href="#" class="btn btn-outline-secondary btn-lg">'.$this->escape($h['secondary'] ?? '了解更多').'</a></div></div>'
            .'<div class="col-lg-6">'.($img ? '<img src="'.$this->escape($img).'" class="img-fluid rounded shadow-lg" alt="">' : '').'</div>'
            .'</div></div></section>';
    }

    /**
     * stats（private实例方法）
     *
     * @return string result
     */
    private function stats(): string
    {
        $stats = (array) $this->get('stats', []);
        if (empty($stats)) {
            return '';
        }
        $html = '<section class="py-5 bg-light"><div class="container"><div class="row text-center g-4">';
        foreach ($stats as $s) {
            $s = (array) $s;
            $html .= '<div class="col-6 col-md-3"><div class="display-6 fw-bold text-primary">'.$this->escape($s['value'] ?? '').'</div><div class="text-muted">'.$this->escape($s['label'] ?? '').'</div></div>';
        }

        return $html.'</div></div></section>';
    }

    /**
     * features（private实例方法）
     *
     * @return string result
     */
    private function features(): string
    {
        $feats = (array) $this->get('features', []);
        if (empty($feats)) {
            return '';
        }
        $html = '<section id="features" class="py-5"><div class="container"><div class="text-center mb-5"><h2 class="fw-bold">核心功能</h2></div><div class="row g-4">';
        foreach ($feats as $f) {
            $f = (array) $f;
            $html .= '<div class="col-md-4"><div class="card h-100 border-0 shadow-sm"><div class="card-body text-center p-4">'
                .'<div class="avatar avatar-lg bg-primary-subtle text-primary mx-auto mb-3"><i class="'.$this->escape($this->iconClass($f['icon'] ?? 'ti ti-bolt', 'ti ti-bolt')).' fs-3"></i></div>'
                .'<h5>'.$this->escape($f['title'] ?? '').'</h5><p class="text-muted mb-0">'.$this->escape($f['text'] ?? '').'</p></div></div></div>';
        }

        return $html.'</div></div></section>';
    }

    /**
     * pricing（private实例方法）
     *
     * @return string result
     */
    private function pricing(): string
    {
        $plans = (array) $this->get('pricing', []);
        if (empty($plans)) {
            return '';
        }
        $html = '<section id="pricing" class="py-5 bg-light"><div class="container"><div class="text-center mb-5"><h2 class="fw-bold">价格方案</h2></div><div class="row g-4 justify-content-center">';
        foreach ($plans as $p) {
            $p = (array) $p;
            $highlight = ! empty($p['highlight']);
            $html .= '<div class="col-lg-4"><div class="card h-100 border-0 shadow-sm'.($highlight ? ' border-primary border-2' : '').'">';
            if ($highlight) {
                $html .= '<div class="ribbon"><span>推荐</span></div>';
            }
            $html .= '<div class="card-body p-4 text-center">';
            $html .= '<h5 class="mb-1">'.$this->escape($p['title'] ?? '').'</h5>';
            $html .= '<div class="display-6 fw-bold my-3">'.$this->escape($p['price'] ?? '').'<small class="text-muted fs-6">/年</small></div>';
            $html .= '<ul class="list-unstyled text-start mb-4">';
            foreach ((array) ($p['features'] ?? []) as $ft) {
                $html .= '<li class="mb-2"><i class="ti ti-circle-check text-success me-2"></i>'.$this->escape($ft).'</li>';
            }
            $html .= '</ul>';
            $html .= '<a href="#" class="btn '.($highlight ? 'btn-primary' : 'btn-outline-primary').' w-100">'.$this->escape($p['button'] ?? '选择').'</a>';
            $html .= '</div></div></div>';
        }

        return $html.'</div></div></section>';
    }

    /**
     * testimonials（private实例方法）
     *
     * @return string result
     */
    private function testimonials(): string
    {
        $ts = (array) $this->get('testimonials', []);
        if (empty($ts)) {
            return '';
        }
        $html = '<section class="py-5"><div class="container"><div class="text-center mb-5"><h2 class="fw-bold">用户评价</h2></div><div class="row g-4">';
        foreach ($ts as $t) {
            $t = (array) $t;
            $av = ! empty($t['avatar']) ? $this->img($t['avatar']) : '';
            $html .= '<div class="col-md-4"><div class="card h-100"><div class="card-body p-4">'
                .'<div class="text-warning mb-2"><i class="ti ti-star-filled"></i><i class="ti ti-star-filled"></i><i class="ti ti-star-filled"></i><i class="ti ti-star-filled"></i><i class="ti ti-star-filled"></i></div>'
                .'<p class="text-muted">“'.$this->escape($t['text'] ?? '').'”</p>'
                .'<div class="d-flex align-items-center mt-3"><div class="avatar avatar-sm me-2"><img src="'.$this->escape($av).'" class="rounded-circle" alt=""></div><div><div class="fw-semibold small">'.$this->escape($t['name'] ?? '').'</div><small class="text-muted">'.$this->escape($t['role'] ?? '').'</small></div></div>'
                .'</div></div></div>';
        }

        return $html.'</div></div></section>';
    }

    /**
     * cta（private实例方法）
     *
     * @return string result
     */
    private function cta(): string
    {
        return '<section class="py-5 bg-primary text-white"><div class="container text-center"><h2 class="fw-bold mb-3">准备好开始了吗？</h2><p class="mb-4 opacity-75">立即创建你的后台，几分钟内上线。</p><a href="#" class="btn btn-light btn-lg">免费开始</a></div></section>';
    }

    /**
     * footer（private实例方法）
     *
     * @return string result
     */
    private function footer(): string
    {
        $f = $this->arrayOpt('footer');
        $links = '';
        foreach ($this->arrayOpt('footer')['links'] ?? [] as $item) {
            $item = (array) $item;
            $links .= '<a href="'.$this->escape($this->safeUrl($item['url'] ?? '#')).'" class="text-white-50 text-decoration-none">'
                .$this->text($item['label'] ?? $item['text'] ?? '').'</a>';
        }
        $brand = $this->stringOpt('brand') !== '' ? $this->stringOpt('brand') : (string) XfAdmin::setting('brand.name', 'XfAdmin');
        $text = $f['text'] ?? ('© '.date('Y').' '.$brand);

        return '<footer class="landing-footer py-4"><div class="container d-flex flex-wrap justify-content-between align-items-center gap-3">'
            .'<span class="text-white-50">'.$this->text($text).'</span>'
            .($links !== '' ? '<nav class="d-flex flex-wrap gap-3" aria-label="页脚导航">'.$links.'</nav>' : '')
            .'</div></footer>';
    }
}
