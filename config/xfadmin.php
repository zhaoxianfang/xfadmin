<?php

/**
 * XfAdmin 配置
 */
return [
    // 静态资源基础 URL（发布后指向 public 下的目录）
    // Laravel: php artisan vendor:publish --tag=xfadmin-assets  => public/zxf/xfadmin
    // ThinkPHP: php think xfadmin:publish                       => public/zxf/xfadmin
    // 也可指向远程 CDN，例如 https://cdn.example.com/xfadmin
    'assets_url' => '/zxf/xfadmin',

    // 资源版本号（附加 ?v= 用于浏览器缓存刷新，与 XfAdmin::VERSION 保持一致）
    'version' => '1.0.6',

    // 内容安全策略（CSP）
    // nonce 为 null 时不输出任何 nonce 属性（与未启用 CSP 时完全一致）；
    // 启用严格 CSP 的项目可在中间件中生成 nonce 后调用 XfAdmin::setCspNonce($nonce)，
    // 包内所有 <script>/<style>（含组件内联初始化代码）会自动携带该 nonce。
    'csp' => [
        'nonce' => null,
    ],

    // 主题默认外观（渲染到 <html> 的 data-* 属性，运行时可被浏览器端 config.js 持久化覆盖）
    //
    // 注意：INSPINIA v4.1.0 模板 assets/js/config.js 的 defaultConfig 在属性缺失时回落为
    // skin=classic / menu.color=dark（theme 回落 light）；本包刻意采用 skin=modern /
    // menu.color=gradient 作为项目默认，并由 Page 组件显式输出全部 data-* 主题属性，
    // 避免被浏览器端 config.js 的默认值覆盖。修改前请同步核对模板 config.js 与
    // Page::html() 的主题输出，避免出现首屏外观偏差。
    'theme' => [
        'skin' => 'modern',    // classic | material | modern | saas | flat
        'mode' => 'light',     // light | dark | system
        'layout' => 'vertical',  // vertical | horizontal | dual
        'layout_position' => 'fixed',     // fixed | scrollable
        'layout_width' => 'fluid',     // fluid | boxed
        'topbar_color' => 'light',     // light | dark | gray | gradient
        'menu_color' => 'gradient',  // light | dark | gray | gradient | image
        'sidenav_size' => 'default',   // default | compact | condensed | on-hover | on-hover-active | offcanvas | full | fullscreen
        'sidenav_user' => true,        // 侧边栏是否显示用户卡片
    ],

    // 品牌信息
    'brand' => [
        'name' => 'XfAdmin',
        'logo' => null,        // 大 logo（浅色背景）为 null 时使用包内默认
        'logo_dark' => null,        // 大 logo（深色背景）
        'logo_sm' => null,        // 小 logo
        'favicon' => '/favicon.ico', // 默认使用项目 public/favicon.ico；null 表示回退该默认，false/'' 关闭输出
        'home_url' => '/',
    ],

    // 页脚
    'footer' => [
        'text' => null,              // null 时自动生成版权文案
        'right' => null,             // 右侧自定义 HTML（调用方保证可信）
        'icp' => null,               // ICP 备案号，如 '粤ICP备2026000000号'
        'icp_url' => null,           // ICP 链接（null 时默认 https://beian.miit.gov.cn/）
        'police' => null,            // 网安备案号，如 '粤公网安备 44030000000000号'
        'police_url' => null,        // 网安链接（null 时默认 https://www.beian.gov.cn/）
        'police_icon' => null,       // 网安备案图标（null 时用包内 police.png）
        'links' => [],               // 底部导航链接组 [{label, url}]
        'support' => null,           // 技术支持文案
        'brand_url' => null,         // 版权品牌跳转链接
        'groups' => [],              // 多列链接组 [{title, items:[{label,url}]}]
    ],

    // 验证码图片地址（null 时使用 Captcha 组件内置 SVG 占位图）
    'captcha_url' => null,
];
