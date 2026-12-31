<?php
/**
 * Here is your custom functions.
 */
/**
 * 构建树形结构数据
 */
function buildTreeData($menus, $parentId = null): array
{
    $tree = [];

    foreach ($menus as $menu) {
        if ($menu->parent_id == $parentId) {
            $children = buildTreeData($menus, $menu->id);
            if (!empty($children)) {
                $menu->children = $children;
            }
            $tree[] = $menu;
        }
    }

    return $tree;
}