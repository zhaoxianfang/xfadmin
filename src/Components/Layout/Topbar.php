<?php

declare(strict_types=1);

namespace zxf\XfAdmin\Components\Layout;

use zxf\XfAdmin\Components\Component;
use zxf\XfAdmin\XfAdmin;

/**
 * 顶部导航栏
 *
 * XfAdmin::topbar([
 *     'brand'         => true,            // 顶栏品牌 logo
 *     'search'        => true,            // 搜索框
 *     'left'          => '自定义HTML',     // 左侧附加插槽
 *     'theme_toggle'  => true,            // 明暗切换按钮
 *     'fullscreen'    => true,            // 全屏按钮
 *     'customizer'    => true,            // 主题定制按钮
 *     'languages'     => [['flag'=>..,'name'=>'中文','code'=>'zh'], ...],
 *     'notifications' => ['count' => 3, 'items' => [['title'=>..,'text'=>..,'time'=>..,'avatar'=>..,'icon'=>..,'url'=>..]], 'all_url' => '#'],
 *     'messages'      => ['count' => 7, 'title'=>'消息', 'items' => [['from'=>..,'avatar'=>..,'text'=>..,'time'=>..,'url'=>..,'unread'=>true]], 'all_url'=>'#'],
 *     'apps'          => ['items' => [['icon'=>'ti ti-mail','text'=>'邮件','url'=>'#','variant'=>'primary'], ...]],
 *     'search_modal'  => true,              // 点击搜索图标弹出全屏搜索模态（需 search=true）
 *     'search_action' => '/search',         // 搜索提交地址（null=派发 xf:topbar-search 事件或联动页面表格）
 *     'search_name'   => 'search',          // 搜索参数名
 *     'search_method' => 'get',             // get | post
 *     'search_hotkey' => 'Ctrl+K',          // 唤起搜索快捷键（前端绑定）
 *     'user'          => ['name'=>'张三','role'=>'管理员','avatar'=>'/a.jpg','items'=>[['text'=>'退出','icon'=>'ti ti-logout-2','url'=>'/logout']]],
 *     'right'         => '自定义HTML',     // 右侧附加插槽
 *     'container_fluid' => true,           // true=全宽容器 / false=居中容器
 *     'sticky'        => false,            // true=吸顶
 * ])
 */
class Topbar extends Component
{
    /**
     * defaults（protected实例方法）
     *
     * @return array result
     */
    protected function defaults(): array
    {
        return [
            'brand' => true,
            'search' => true,
            'search_placeholder' => 'Search...',
            'search_action' => null,           // 搜索提交地址（null=仅派发 xf:topbar-search 事件，不整页跳转）
            'search_name' => 'search',         // 搜索参数名
            'search_method' => 'get',          // get | post
            'search_hotkey' => 'Ctrl+K',       // 唤起搜索的快捷键提示（前端绑定）
            'search_modal' => false,           // 点击搜索图标弹出全屏模态（替代内联搜索框）
            'left' => null,
            'theme_toggle' => true,
            'fullscreen' => true,
            'customizer' => true,
            'languages' => [],
            'notifications' => false,
            'messages' => false,
            'apps' => false,
            'user' => false,
            'right' => null,
            'container_fluid' => true,   // true=container-fluid（默认全宽）/ false=container（窄屏居中）
            'sticky' => false,           // true=吸顶（sticky-top）
        ];
    }

    /**
     * html（protected实例方法）
     *
     * @return string result
     */
    protected function html(): string
    {
        $html = '<header'.$this->attrs(['class' => 'app-topbar'.($this->get('sticky') ? ' sticky-top' : '')]).'>';
        $html .= '<div class="'.($this->get('container_fluid') ? 'container-fluid' : 'container').' topbar-menu">';

        // 左侧
        $html .= '<div class="d-flex align-items-center gap-2">';
        $html .= $this->renderBrand();
        $html .= '<button class="sidenav-toggle-button btn btn-primary btn-icon" type="button" aria-label="切换侧边栏菜单"><i class="ti ti-menu-4 fs-22"></i></button>';
        if ($this->get('search')) {
            $html .= $this->renderSearch();
        }
        $html .= $this->raw($this->get('left'));
        $html .= '</div>';

        // 右侧
        $html .= '<div class="d-flex align-items-center gap-2">';
        $html .= $this->raw($this->get('right'));
        $html .= $this->renderLanguages();
        $html .= $this->renderMessages();
        $html .= $this->renderApps();
        $html .= $this->renderNotifications();
        if ($this->get('customizer')) {
            $html .= '<div class="topbar-item d-none d-sm-flex"><button class="topbar-link" type="button" aria-label="打开主题设置" data-bs-toggle="offcanvas" data-bs-target="#theme-settings-offcanvas"><i class="ti ti-settings fs-xxl"></i></button></div>';
        }
        if ($this->get('fullscreen')) {
            $html .= '<div class="topbar-item d-none d-sm-flex"><button class="topbar-link" type="button" aria-label="切换全屏" data-toggle="fullscreen"><i class="ti ti-maximize fs-xxl"></i></button></div>';
        }
        if ($this->get('theme_toggle')) {
            $html .= '<div class="topbar-item"><button class="topbar-link" id="light-dark-mode" type="button" aria-label="切换深色 / 浅色主题"><i class="ti ti-moon fs-xxl mode-icon icon-moon"></i><i class="ti ti-sun fs-xxl mode-icon icon-sun"></i></button></div>';
        }
        $html .= $this->renderUser();
        $html .= '</div>';

        $html .= '</div></header>';

        return $html;
    }

    /**
     * render Brand（protected实例方法）
     *
     * @return string result
     */
    protected function renderBrand(): string
    {
        if (! $this->get('brand')) {
            return '';
        }
        $brand = is_array($this->get('brand')) ? $this->get('brand') : [];
        $brand += (array) XfAdmin::setting('brand', []);
        $assets = XfAdmin::assets();
        $url = $brand['url'] ?? $brand['home_url'] ?? '/';
        $logo = $brand['logo'] ?? $assets->url('images/logo.png');
        $logoDk = $brand['logo_dark'] ?? $assets->url('images/logo-black.png');
        $logoSm = $brand['logo_sm'] ?? $assets->url('images/logo-sm.png');

        return '<div class="logo-topbar">'
            .'<a href="'.$this->escape($this->safeUrl($url)).'" class="logo-light">'
            .'<span class="logo-lg"><img src="'.$this->escape($logo).'" alt="logo"></span>'
            .'<span class="logo-sm"><img src="'.$this->escape($logoSm).'" alt="small logo"></span></a>'
            .'<a href="'.$this->escape($this->safeUrl($url)).'" class="logo-dark">'
            .'<span class="logo-lg"><img src="'.$this->escape($logoDk).'" alt="dark logo"></span>'
            .'<span class="logo-sm"><img src="'.$this->escape($logoSm).'" alt="small logo"></span></a>'
            .'</div>';
    }

    /**
     * render Languages（protected实例方法）
     *
     * @return string result
     */
    protected function renderLanguages(): string
    {
        $languages = (array) $this->get('languages', []);
        if ($languages === []) {
            return '';
        }
        $current = null;
        foreach ($languages as $lang) {
            if (! empty($lang['active'])) {
                $current = $lang;
                break;
            }
        }
        // languages 可能为关联数组（如 ['zh'=>[...],'en'=>[...]]），$languages[0] 未必存在，
        // 需 array_values 取首个元素兜底
        $current ??= array_values($languages)[0] ?? null;

        $html = '<div class="topbar-item"><div class="dropdown">'
            .'<button class="topbar-link dropdown-toggle drop-arrow-none" data-bs-toggle="dropdown" data-bs-offset="0,25" type="button" aria-haspopup="menu" aria-expanded="false" aria-label="选择语言">';
        $html .= isset($current['flag'])
            ? '<img src="'.$this->escape($this->img($current['flag'])).'" alt="language" class="w-100 rounded" height="18" style="height:18px;">'
            : '<span class="fw-semibold">'.$this->escape($current['name'] ?? '').'</span>';
        $html .= '</button><div class="dropdown-menu dropdown-menu-end">';
        foreach ($languages as $lang) {
            $lang = (array) $lang;
            $flag = isset($lang['flag']) ? '<img src="'.$this->escape($this->img($lang['flag'])).'" alt="lang" class="me-1 rounded" height="18" style="height:18px;"> ' : '';
            $html .= '<a href="'.$this->escape($this->safeUrl($lang['url'] ?? 'javascript:void(0);')).'" class="dropdown-item"'
                .(isset($lang['code']) ? ' data-lang-code="'.$this->escape($lang['code']).'"' : '').'>'
                .$flag.'<span class="align-middle">'.$this->escape($lang['name'] ?? '').'</span></a>';
        }
        $html .= '</div></div></div>';

        return $html;
    }

    /**
     * render Notifications（protected实例方法）
     *
     * @return string result
     */
    protected function renderNotifications(): string
    {
        $conf = $this->get('notifications');
        if (! $conf) {
            return '';
        }
        $conf = (array) $conf;
        $items = (array) ($conf['items'] ?? []);
        $count = $conf['count'] ?? count($items);

        $html = '<div class="topbar-item"><div class="dropdown">'
            .'<button class="topbar-link dropdown-toggle drop-arrow-none position-relative" data-bs-toggle="dropdown" data-bs-offset="0,25" type="button" data-bs-auto-close="outside" aria-haspopup="menu" aria-expanded="false" aria-label="通知中心">'
            .'<i class="ti ti-bell fs-xxl"></i>';
        if ($count > 0) {
            $html .= '<span class="position-absolute topbar-badge fs-xxs translate-middle badge bg-danger rounded-pill">'.$this->escape($count).'</span>';
        }
        $html .= '</button><div class="dropdown-menu p-0 dropdown-menu-start dropdown-menu-lg" style="min-height: 300px;">';
        $html .= '<div class="p-2 border-top-0 border-start-0 border-end-0 border-dashed border"><div class="row align-items-center"><div class="col">'
            .'<h6 class="m-0 fs-md fw-semibold">'.$this->escape($conf['title'] ?? '通知').'</h6></div></div></div>';
        $html .= '<div style="max-height: 300px;" data-simplebar>';
        foreach ($items as $item) {
            $item = (array) $item;
            $media = '';
            if (isset($item['avatar'])) {
                $media = '<img src="'.$this->escape($this->img($item['avatar'])).'" class="avatar-md rounded-circle" alt="">';
            } elseif (isset($item['icon'])) {
                $variant = $this->enum($this->scalarText($item['variant'] ?? 'primary'), ['primary', 'secondary', 'success', 'info', 'warning', 'danger', 'dark'], 'primary');
                $media = '<div class="avatar-md"><span class="avatar-title bg-'.$variant.'-subtle text-'.$variant.' rounded-circle"><i class="'.$this->escape($this->iconClass($item['icon'])).' fs-22"></i></span></div>';
            }
            $html .= '<div class="dropdown-item notification-item py-2 text-wrap">'
                .'<a href="'.$this->escape($this->safeUrl($item['url'] ?? 'javascript:void(0);')).'" class="d-flex align-items-center gap-2 text-reset">'
                .'<span class="flex-shrink-0">'.$media.'</span>'
                .'<span class="flex-grow-1 text-muted">'
                .(isset($item['title']) ? '<span class="fw-medium text-body">'.$this->escape($item['title']).'</span> ' : '')
                .$this->escape($item['text'] ?? '')
                .(isset($item['time']) ? '<br><span class="fs-xs">'.$this->escape($item['time']).'</span>' : '')
                .'</span></a></div>';
        }
        $html .= '</div>';
        if (! empty($conf['all_url'])) {
            $html .= '<a href="'.$this->escape($this->safeUrl($conf['all_url'])).'" class="dropdown-item text-center text-reset text-decoration-underline link-offset-2 fw-bold notify-item border-top border-light py-2">'
                .$this->escape($conf['all_text'] ?? '查看全部').'</a>';
        }
        $html .= '</div></div></div>';

        return $html;
    }

    /**
     * 消息中心入口（与 TopNav 风格一致）。
     * 配置：messages => ['count'=>int,'title'=>str,'items'=>[['from'=>,'avatar'=>,'text'=>,'time'=>,'url'=>,'unread'=>bool]],'all_url'=>,'all_text'=>]
     */
    protected function renderMessages(): string
    {
        $conf = $this->get('messages');
        if (! $conf) {
            return '';
        }
        $conf = (array) $conf;
        $items = (array) ($conf['items'] ?? []);
        $count = $conf['count'] ?? count($items);

        $html = '<div class="topbar-item"><div class="dropdown">'
            .'<button class="topbar-link dropdown-toggle drop-arrow-none position-relative" data-bs-toggle="dropdown" data-bs-offset="0,25" type="button" data-bs-auto-close="outside" aria-haspopup="menu" aria-expanded="false" aria-label="站内消息">'
            .'<i class="ti ti-message-2 fs-xxl"></i>';
        if ($count > 0) {
            $html .= '<span class="position-absolute topbar-badge fs-xxs translate-middle badge bg-danger rounded-pill">'.$this->escape($count).'</span>';
        }
        $html .= '</button><div class="dropdown-menu p-0 dropdown-menu-start dropdown-menu-lg" style="min-height: 300px;">';
        $html .= '<div class="p-2 border-top-0 border-start-0 border-end-0 border-dashed border"><div class="row align-items-center"><div class="col">'
            .'<h6 class="m-0 fs-md fw-semibold">'.$this->escape($conf['title'] ?? '消息').'</h6></div></div></div>';
        $html .= '<div style="max-height: 300px;" data-simplebar>';
        foreach ($items as $item) {
            $item = (array) $item;
            $variant = $this->enum($this->scalarText($item['variant'] ?? 'info'), ['primary', 'secondary', 'success', 'info', 'warning', 'danger', 'dark'], 'info');
            $avatar = isset($item['avatar']) ? '<img src="'.$this->escape($this->img($item['avatar'])).'" class="avatar-md rounded-circle" alt="">'
                : '<div class="avatar-md"><span class="avatar-title bg-'.$variant.'-subtle text-'.$variant.' rounded-circle"><i class="ti ti-user fs-22"></i></span></div>';
            $html .= '<div class="dropdown-item py-2 text-wrap'.(! empty($item['unread']) ? ' unread' : '').'">'
                .'<a href="'.$this->escape($this->safeUrl($item['url'] ?? 'javascript:void(0);')).'" class="d-flex align-items-center gap-2 text-reset">'
                .'<span class="flex-shrink-0">'.$avatar.'</span>'
                .'<span class="flex-grow-1">'
                .'<span class="fw-medium text-body">'.$this->escape($item['from'] ?? '').'</span>'
                .'<span class="d-block text-muted">'.$this->escape($item['text'] ?? '').'</span>'
                .(isset($item['time']) ? '<small class="text-muted">'.$this->escape($item['time']).'</small>' : '')
                .'</span></a></div>';
        }
        $html .= '</div>';
        if (! empty($conf['all_url'])) {
            $html .= '<a href="'.$this->escape($this->safeUrl($conf['all_url'])).'" class="dropdown-item text-center text-reset text-decoration-underline link-offset-2 fw-bold border-top border-light py-2">'
                .$this->escape($conf['all_text'] ?? '查看全部').'</a>';
        }
        $html .= '</div></div></div>';

        return $html;
    }

    /**
     * 应用启动器入口（九宫格图标下拉）。
     * 配置：apps => [
     *     'title'   => str,
     *     'variant' => 'grid'|'rounded',     // grid=方角九宫格（默认）；rounded=圆形图标（对齐后台模板 #apps-dropdown-rounded）
     *     'all_url' => str, 'all_text' => str,
     *     'add_url' => str, 'add_text' => str,
     *     'items'   => [['icon'=>,'text'=>,'url'=>,'variant'=>], ...],
     * ]
     * 圆形变体输出容器 id="apps-dropdown-rounded"，与后台模板（INSPINIA v4）顶栏 App Launcher 标记一致，
     * 便于样式挂钩与 JS 定位（xfadmin.js 的 initAppsDropdown）。
     */
    protected function renderApps(): string
    {
        $conf = $this->get('apps');
        if (! $conf) {
            return '';
        }
        $conf = (array) $conf;
        $items = $conf['items'] ?? [];
        if ($items === []) {
            return '';
        }
        $variant = strtolower((string) ($conf['variant'] ?? 'grid'));
        $rounded = $variant === 'rounded';

        $html = '<div class="topbar-item"><div class="dropdown">'
            .'<button class="topbar-link dropdown-toggle drop-arrow-none" data-bs-toggle="dropdown" data-bs-offset="0,25" type="button" aria-haspopup="menu" aria-expanded="false">'
            .'<i class="ti ti-layout-grid fs-xxl"></i></button>';
        $menuCls = 'dropdown-menu dropdown-menu-start p-2'.($rounded ? ' apps-dropdown-rounded-menu' : '');
        $html .= '<div class="'.$menuCls.'"'.($rounded ? ' id="apps-dropdown-rounded"' : '').' style="min-width: 280px;">';
        if (! empty($conf['title'])) {
            $html .= '<h6 class="dropdown-header">'.$this->escape($conf['title']).'</h6>';
        }
        $html .= '<div class="row g-1 app-launcher-grid'.($rounded ? ' app-launcher-rounded' : '').'">';
        foreach ($items as $item) {
            $item = (array) $item;
            $iv = $this->enum($this->scalarText($item['variant'] ?? 'primary'), ['primary', 'secondary', 'success', 'info', 'warning', 'danger', 'dark'], 'primary');
            $shape = $rounded ? 'rounded-circle' : 'rounded';
            $html .= '<div class="col-4">'
                .'<a href="'.$this->escape($this->safeUrl($item['url'] ?? 'javascript:void(0);')).'" class="d-flex flex-column align-items-center text-reset text-decoration-none rounded p-2 app-launcher-item">'
                .'<span class="avatar-md mb-1"><span class="avatar-title bg-'.$iv.'-subtle text-'.$iv.' '.$shape.'"><i class="'.$this->escape($this->iconClass($item['icon'] ?? 'ti ti-apps', 'ti ti-apps')).' fs-22"></i></span></span>'
                .'<small class="text-truncate">'.$this->escape($item['text'] ?? '').'</small>'
                .'</a></div>';
        }
        $html .= '</div>';
        // 底部操作：查看全部 / 添加应用
        $foot = '';
        if (! empty($conf['all_url']) || ! empty($conf['add_url'])) {
            $foot .= '<div class="d-flex gap-2 mt-2 pt-2 border-top app-launcher-foot">';
            if (! empty($conf['all_url'])) {
                $foot .= '<a href="'.$this->escape($this->safeUrl($conf['all_url'])).'" class="btn btn-sm btn-soft-primary flex-fill">'.$this->escape($conf['all_text'] ?? '查看全部应用').'</a>';
            }
            if (! empty($conf['add_url'])) {
                $foot .= '<a href="'.$this->escape($this->safeUrl($conf['add_url'])).'" class="btn btn-sm btn-soft-secondary flex-fill"><i class="ti ti-plus me-1"></i>'.$this->escape($conf['add_text'] ?? '添加应用').'</a>';
            }
            $foot .= '</div>';
        }
        $html .= $foot;
        $html .= '</div></div></div>';

        return $html;
    }

    /**
     * 顶部搜索区（内联 / 全屏模态两种模式）
     *
     * 统一使用 resolveId() 生成唯一 id，避免同页多个 Topbar 实例 DOM id 冲突；
     * 内联与模态均输出 <form role="search">，回车即可提交；
     * 未配置 search_action 时由前端派发 `xf:topbar-search` 事件供业务接管。
     */
    protected function renderSearch(): string
    {
        // resolveId() 对同一实例只缓存一个 id，故先取唯一基址再派生多个 DOM id，
        // 避免 input id 与 modal id 相同造成冲突
        $baseId = $this->resolveId('xf-topbar');
        $searchId = $baseId.'-search';
        $modalId = $baseId.'-search-modal';
        $ph = $this->escape($this->get('search_placeholder'));
        $name = $this->escape(is_scalar($this->get('search_name')) ? (string) $this->get('search_name') : 'search');
        $action = $this->get('search_action');
        $method = strtolower($this->stringOpt('search_method', 'get')) === 'post' ? 'post' : 'get';
        $actionAttr = is_scalar($action) && $action !== ''
            ? ' action="'.$this->escape($this->safeUrl((string) $action)).'" method="'.$method.'"'
            : '';
        $hotkey = is_scalar($this->get('search_hotkey')) ? (string) $this->get('search_hotkey') : '';

        if ($this->get('search_modal')) {
            $html = '<div class="topbar-item d-none d-xl-flex">'
                .'<button class="topbar-link" type="button" aria-label="打开搜索" data-bs-toggle="modal"'
                .' data-bs-target="#'.$this->escape($modalId).'" data-xf-search-hotkey="'.$this->escape($hotkey).'">'
                .'<i class="ti ti-search fs-xxl"></i></button></div>';
            $html .= '<div class="modal fade" id="'.$this->escape($modalId).'" tabindex="-1" aria-labelledby="'.$this->escape($modalId).'-title" aria-hidden="true">'
                .'<div class="modal-dialog modal-dialog-centered modal-lg">'
                .'<div class="modal-content border-0 shadow">'
                .'<div class="modal-body p-3">'
                .'<form role="search"'.$actionAttr.' data-xf-topbar-search>'
                .'<h2 class="visually-hidden" id="'.$this->escape($modalId).'-title">全局搜索</h2>'
                .'<div class="position-relative">'
                .'<input type="search" id="'.$this->escape($searchId).'" class="form-control form-control-lg ps-5"'
                .' name="'.$name.'" placeholder="'.$ph.'" aria-label="'.$ph.'" autocomplete="off">'
                .'<button type="submit" class="btn btn-link position-absolute top-50 translate-middle-y ms-2 p-0 border-0 bg-transparent text-muted" aria-label="提交搜索">'
                .'<i class="ti ti-search fs-18"></i></button>'
                .'</div>'
                .'<div class="mt-3 text-muted small d-flex justify-content-between align-items-center">'
                .'<span><i class="ti ti-info-circle me-1"></i>'.$this->escape(is_scalar($this->get('search_hint')) ? (string) $this->get('search_hint') : '输入关键字后回车进行搜索').'</span>'
                .($hotkey !== '' ? '<kbd class="fw-normal">'.$this->escape($hotkey).'</kbd>' : '')
                .'</div></form>'
                .'</div></div></div></div>';

            return $html;
        }

        return '<form class="app-search d-none d-xl-flex" role="search"'.$actionAttr.' data-xf-topbar-search>'
            .'<input type="search" id="'.$this->escape($searchId).'" class="form-control topbar-search"'
            .' name="'.$name.'" placeholder="'.$ph.'" aria-label="'.$ph.'" autocomplete="off"'
            .($hotkey !== '' ? ' data-xf-search-hotkey="'.$this->escape($hotkey).'"' : '') .'>'
            .'<button type="submit" class="btn btn-link app-search-icon text-muted p-0 border-0 bg-transparent" aria-label="提交搜索">'
            .'<i class="ti ti-search"></i></button>'
            .'</form>';
    }

    /**
     * render User（protected实例方法）
     *
     * @return string result
     */
    protected function renderUser(): string
    {
        $user = $this->get('user');
        if (! $user || ! is_array($user) && ! is_object($user)) {
            return '';
        }
        $user = (array) $user;
        // 头像地址统一走 img()：拦截 javascript:/vbscript: 等危险伪协议，
        // 与 TopNav 保持同一套安全策略（此前直接透传 $user['avatar'] 存在 XSS 载体风险）
        $avatar = $this->img($user['avatar'] ?? 'users/user-2.jpg');
        $name = is_scalar($user['name'] ?? null) ? (string) $user['name'] : '';
        $role = is_scalar($user['role'] ?? ($user['subtitle'] ?? null)) ? (string) ($user['role'] ?? $user['subtitle']) : '';
        $signature = is_scalar($user['signature'] ?? null) ? (string) $user['signature'] : '';

        $html = '<div class="topbar-item nav-user"><div class="dropdown">'
            .'<a class="topbar-link dropdown-toggle drop-arrow-none px-2" data-bs-toggle="dropdown" data-bs-offset="0,16" href="#!"'
            .' aria-haspopup="menu" aria-expanded="false" aria-label="'.($name !== '' ? $this->escape('用户菜单：'.$name) : '用户菜单').'">'
            .'<img src="'.$this->escape($avatar).'" class="rounded-circle avatar-md me-lg-2" alt="'.($name !== '' ? $this->escape($name) : 'user-image').'">'
            .'<div class="d-lg-flex align-items-center gap-1 d-none">'
            .'<h5 class="my-0">'.$this->escape($name).'</h5>'
            .'<i class="ti ti-chevron-down align-middle"></i></div></a>'
            .'<div class="dropdown-menu dropdown-menu-end">';
        // 用户卡片：头像 / 昵称 / 角色 / 签名（与 TopNav 统一，缺省时不产生空块）
        if ($name !== '' || $role !== '' || $signature !== '') {
            $html .= '<div class="dropdown-header noti-title bg-primary-subtle rounded-top">'
                .'<div class="d-flex align-items-center">'
                .'<img src="'.$this->escape($avatar).'" class="rounded-circle avatar-md me-2" alt="'.($name !== '' ? $this->escape($name) : 'user-image').'">'
                .'<div class="flex-grow-1 overflow-hidden">'
                .'<h6 class="mb-0 text-truncate">'.$this->escape($name).'</h6>';
            if ($role !== '') {
                $html .= '<span class="fs-xs text-muted text-truncate d-block">'.$this->escape($role).'</span>';
            }
            $html .= '</div></div>';
            if ($signature !== '') {
                $html .= '<p class="mt-2 mb-0 fs-xs text-muted text-truncate-2">'.$this->escape($signature).'</p>';
            }
            $html .= '</div>';
        }
        if (! empty($user['header']) && is_scalar($user['header'])) {
            $html .= '<div class="dropdown-header noti-title"><h6 class="text-overflow m-0">'.$this->escape((string) $user['header']).'</h6></div>';
        }
        foreach ((array) ($user['items'] ?? []) as $item) {
            if (! is_array($item) && ! is_object($item)) {
                continue;
            }
            $item = (array) $item;
            if (($item['divider'] ?? false) === true) {
                $html .= '<div class="dropdown-divider"></div>';

                continue;
            }
            $icon = isset($item['icon']) && is_scalar($item['icon'])
                ? '<i class="'.$this->escape((string) $item['icon']).' me-2 fs-17 align-middle"></i>' : '';
            $html .= '<a href="'.$this->escape($this->safeUrl($item['url'] ?? '#!')).'" class="dropdown-item '.$this->escape(is_scalar($item['class'] ?? null) ? (string) $item['class'] : '').'">'
                .$icon.'<span class="align-middle">'.$this->escape(is_scalar($item['text'] ?? null) ? (string) $item['text'] : '').'</span></a>';
        }
        $html .= '</div></div></div>';

        return $html;
    }
}
