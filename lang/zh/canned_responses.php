<?php

declare(strict_types=1);

return [
    'title' => '已保存的回复',
    'description' => '团队可在收件箱中插入的回复。',
    'new' => '新建已保存回复',
    'search' => '搜索已保存的回复...',
    'empty_title' => '还没有已保存的回复',
    'empty_description' => '保存常用的回复，一键插入到你的回复中。',
    'no_search_results' => '没有与搜索匹配的已保存回复',
    'try_different_search' => '换个关键词试试，或清除搜索。',
    'save_failed' => '无法保存回复。请重试。',
    'actions' => [
        'edit' => '编辑已保存回复',
        'delete' => '删除已保存回复',
    ],
    'form' => [
        'name' => '名称',
        'name_placeholder' => '例如：感谢评论',
        'content' => '回复',
        'content_placeholder' => '{first_name}，感谢你的评论！',
        'variables' => '会替换为你回复的人：',
        'variable_titles' => [
            'name' => '全名',
            'first_name' => '名字',
            'username' => '用户名',
        ],
    ],
    'create' => [
        'title' => '新建已保存回复',
        'description' => '保存一条常用的回复。',
        'submit' => '保存',
    ],
    'edit' => [
        'title' => '编辑已保存回复',
        'description' => '更改会应用到工作区的所有人。',
        'submit' => '保存更改',
    ],
    'delete' => [
        'title' => '删除已保存回复',
        'description' => '“:name”将从工作区的所有人中删除。',
        'confirm' => '删除',
    ],
    'picker' => [
        'open' => '打开已保存的回复',
        'manage' => '管理已保存的回复',
        'search' => '搜索',
        'insert' => '插入',
    ],
];
