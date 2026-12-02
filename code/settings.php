<?php
namespace TypechoPlugin\TypechoPro;

use Typecho\Widget\Helper\Form;
use Typecho\Widget\Helper\Layout;
use TypechoPlugin\TypechoPro\Captcha\ActionRoutes;
use Widget\Options;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

function pluginSettingsForm(Form $form, bool $page): void
{
    $toolbar = new Form\Element\Radio('plugin_toolbar', ['1' => '开启', '0' => '关闭'], '0', '工具栏开关');
    $captcha = new Form\Element\Radio('plugin_captcha', ['1' => '开启', '0' => '关闭'], '0', '验证码开关');
    $scenes = new Form\Element\Checkbox('plugin_captcha_scenes', ['login' => '后台登录', 'comment' => '文章评论'], ['login'], '使用场景',
        '开启登录验证需要浏览器支持 Cookie 和 JavaScript。保存后请保留当前已登录窗口，在另一个窗口确认能正常登录。');
    $types = new Form\Element\Checkbox('plugin_captcha_types', ['code' => '字母数字', 'math' => '数学题'], ['code'], '题型',
        '可同时选择两种，由插件随机出题。');
    $length = new Form\Element\Select('plugin_captcha_length', ['4' => '4 位', '5' => '5 位', '6' => '6 位'], '4', '字母数字长度');

    if ($page) {
        $form->setAttribute('class', 'typecho-pro-settings');
        $saved = Plugin::pluginSettings();
        $assets = new Layout('div');
        $assets->html('<link rel="stylesheet" href="' . Plugin::pluginAsset('settings.css') . '">'
            . '<script src="' . Plugin::pluginAsset('settings.js') . '" defer></script>'
            . '<p class="typecho-pro-intro">按需开启功能。开关和验证码选项在保存设置后生效。</p>');
        $form->addItem($assets);
        $form->addItem(pluginSettingsHeading('前台编辑工具栏', '登录后，在站点顶部进入后台、撰写或编辑当前内容；访客看不到工具栏。', $saved['plugin_toolbar'] === '1'));
    }
    $form->addInput($toolbar);

    if ($page) {
        $form->addItem(pluginSettingsHeading('SVG 验证码', '为后台登录或文章评论添加本地验证码，不依赖外部服务。', $saved['plugin_captcha'] === '1'));
        $loginOwner = Options::alloc()->actionTable[ActionRoutes::LOGIN] ?? null;
        if ($loginOwner !== null && $loginOwner !== ActionRoutes::HANDLER) {
            $notice = new Layout('p', ['class' => 'typecho-pro-note']);
            $notice->html('后台登录路由已被其他插件占用。要开启登录验证码，请先解除冲突；无需因此关闭工具栏。');
            $form->addItem($notice);
        }
        $scenes->setAttribute('data-typecho-pro-captcha-field', '');
        $types->setAttribute('data-typecho-pro-captcha-field', '');
        $length->setAttribute('data-typecho-pro-captcha-field', '');
        $length->setAttribute('data-typecho-pro-code-field', '');
    }
    foreach ([$captcha, $scenes, $types, $length] as $input) $form->addInput($input);

    if ($page) {
        $form->addItem(pluginSettingsHeading('版本与更新', '检查 TypechoPro 的正式发行版。', null, true));
        require_once __DIR__ . '/update-admin.php';
        pluginUpdatePanel($form, Plugin::pluginAsset('update-admin.js'));
    }
}

function pluginSettingsHeading(string $title, string $description, ?bool $enabled, bool $update = false): Layout
{
    $attrs = ['class' => 'typecho-pro-section'];
    if ($update) $attrs['data-typecho-pro-update'] = '';
    $section = new Layout('div', $attrs);
    $status = $enabled === null ? '' : '<span class="typecho-pro-status" data-enabled="' . (int) $enabled . '">'
        . ($enabled ? '当前已开启' : '当前已关闭') . '</span>';
    $section->html('<div class="typecho-pro-title"><h3>' . $title . '</h3>' . $status . '</div><p>' . $description . '</p>');
    return $section;
}
