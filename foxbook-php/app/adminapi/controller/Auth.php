<?php

namespace app\adminapi\controller;

use app\model\AdminsModel;
use app\model\RolePermissionModel;
use app\model\PermissionModel;
use app\model\RolesModel;
use Ramsey\Uuid\Uuid;
use Respect\Validation\Exceptions\ValidationException;
use Respect\Validation\Validator as v;
use support\Redis;
use Webman\Http\Request;

class Auth extends BaseAdminApi
{
    protected $dataModel = AdminsModel::class;
    protected array $allowSearch = ['username', 'email', 'status', 'role_id'];

    /**
     * 不需要登录的方法
     */
    protected $noNeedLogin = ['login','logout'];

    /**
     * 管理员登录
     */
    public function login(Request $request)
    {
        try {
            $params = v::input($request->all(), [
                'username' => v::notEmpty()->setName("用户名"),
                'password' => v::notEmpty()->setName('密码'),
                'remember' => v::nullable(v::boolType())->setName('记住密码'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        $admin = AdminsModel::where('username', $params['username'])->first();
//        return password_hash($params['password'], PASSWORD_DEFAULT);

        if ($admin) {
            $password = $admin->password;

            //验证密码，通过则登录成功
            if (password_verify($params['password'], $password)) {
                $token = Uuid::uuid7()->toString();

                $admin->last_login_time = date('Y-m-d H:i:s');
                $admin->last_login_ip = $request->getRealIp();
                $admin->save();

                $ttl = 3600; //一个小时

                if ($params['remember']) {
                    $ttl = 3600 * 24 * 7; //七天
                }

                Redis::setex($token, $ttl, $admin->id);

                return $this->success(["token" => $token, "info" => $admin]);
            } else {
                //密码不一致，登录失败
                return $this->fail("用户名或密码错误！");
            }
        }

        return $this->fail("用户名或密码错误！");
    }

    public function logout(Request $request)
    {
        $token = $request->header('authorization');

        Redis::del($token);

        return $this->success();
    }


    /**
     * 获取当前登录管理员信息
     * @param Request $request
     * @return \support\Response
     */
    public function getInfo(Request $request)
    {
        $adminId = $request->admin_id;

        $admin = AdminsModel::find($adminId);

        return $this->success($admin);
    }

    /**
     * 获取当前登录用户的菜单
     * @param Request $request
     * @return \support\Response
     */
    public function getMenus(Request $request)
    {
        $adminId = $request->admin_id;

        $admin = AdminsModel::find($adminId);

        if (!$admin) {
            return $this->fail('用户不存在');
        }

        $role = RolesModel::find($admin->role_id);

        if(!$role){
          return  $this->fail('角色不存在');
        }

        //如果为创建人角色，则获取系统全权限
        if ($role->is_founder == 1) {
            $menuIds = PermissionModel::where("type", 1)->pluck('id')->toArray();
        } else {
            $where = [
                ["role_id", "=", $admin->role_id]
            ];

            $menuIds = RolePermissionModel::where($where)->pluck('menu_id')->toArray();
        }

        // 获取菜单信息并构建树形结构
        $menuWhere = [
            ["status", "=", 1],
            ["type", "=", 1]
        ];

        $menus = PermissionModel::whereIn('id', $menuIds)->where($menuWhere)->get();

        // 配置管理目前只展示公告配置，其他配置页面保留权限/API能力但不出现在菜单中。
        $menus = $menus->filter(function ($menu) {
            return (string) $menu->parent_id !== '5'
                || (string) $menu->name === 'platformConfigs:announcement';
        })->values();

        $menusTree = buildTreeData($menus, '0');

        return $this->success($menusTree);
    }

    public function getAllMenus(Request $request)
    {
        $queryForm = $request->input('queryForm', []);
        $menus = PermissionModel::orderBy('sort', 'asc')->get();

        if (!empty($queryForm)) {
            $menus = $this->filterMenusForList($menus, $queryForm);
        }

        $menusTree = buildTreeData($menus, '0');

        return $this->success($menusTree);
    }

    public function getParentMenus(Request $request)
    {
        $menus = PermissionModel::where('parent_id', '0')->orderBy('sort', 'asc')->get();

        $menusTree = buildTreeData($menus, '0');

        return $this->success($menusTree);
    }

    public function saveMenus(Request $request)
    {
        $params = $request->only(['id','title','name','path','component','status','icon','parent_id','sort','type']);
        try {
            $params = v::input($params, [
                'id' => v::optional(v::stringType())->setName('菜单ID'),
                'title' => v::stringType()->notEmpty()->length(1, 6)->setName('菜单标题'),
                'name' => v::stringType()->notEmpty()->length(1, 100)->setName('菜单标识'),
                'path' => v::stringType()->notEmpty()->length(1, 100)->setName('访问URL'),
                'component' => v::optional(v::stringType()->length(0, 100))->setName('组件路径'),
                'status' => v::intVal()->in([0,1])->setName('状态'),
                'icon' => v::optional(v::stringType()->length(0, 50))->setName('图标'),
                // 菜单已经改为 UUID 主键，这里父级 ID 也按字符串接收，顶级节点仍用 0 表示。
                'parent_id' => v::optional(v::stringType()->length(1, 36))->setName('父级ID'),
                'sort' => v::optional(v::intVal()->min(0))->setName('排序'),
                'type' => v::optional(v::intVal())->setName('类型'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        $params["meta"] = ["title" => $params["title"]];
        $params['parent_id'] = (string) ($params['parent_id'] ?? '0');

        try {
            // 判断是新增还是编辑
            if (isset($params['id']) && !empty($params['id'])) {
                // 编辑菜单
                $menu = PermissionModel::find($params['id']);
                if (!$menu) {
                    return $this->fail('菜单不存在');
                }

                // 检查菜单标识是否重复（排除自己）
                $existMenu = PermissionModel::where('name', $params['name'])
                    ->where('id', '!=', $params['id'])
                    ->first();
                if ($existMenu) {
                    return $this->fail('菜单标识已存在');
                }

                // 更新菜单
                $menu->update($params);

                return $this->success('菜单更新成功');
            } else {
                // 新增菜单
                // 检查菜单标识是否重复
                $existMenu = PermissionModel::where('name', $params['name'])->first();
                if ($existMenu) {
                    return $this->fail('菜单标识已存在');
                }

                // 创建新菜单
                PermissionModel::create($params);

                return $this->success('菜单创建成功');
            }
        } catch (\Exception $e) {
            return $this->fail('操作失败：' . $e->getMessage());
        }
    }

    public function deleteMenus(Request $request)
    {
        try {
            $params = v::input($request->post(), [
                'id' => v::stringType()->notEmpty()->setName('菜单ID'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        $menuId = $params['id'];

        try {
            // 检查菜单是否存在
            $menu = PermissionModel::find($menuId);
            if (!$menu) {
                return $this->fail('菜单不存在');
            }

            // 检查是否有子菜单
            $hasChildren = PermissionModel::where('parent_id', $menuId)->exists();
            if ($hasChildren) {
                return $this->fail('该菜单下存在子菜单，请先删除子菜单');
            }

            // 检查菜单是否被角色使用
            $isUsedByRole = RolePermissionModel::where('menu_id', $menuId)->exists();
            if ($isUsedByRole) {
                // 删除角色菜单关联
                RolePermissionModel::where('menu_id', $menuId)->delete();
            }

            // 删除菜单
            $menu->delete();

            return $this->success('菜单删除成功');
        } catch (\Exception $e) {
            return $this->fail('删除失败：' . $e->getMessage());
        }
    }

    /**
     * 获取角色列表
     */
    public function getRoles(Request $request)
    {
        $pageSize = $request->input('pageSize', 10);
        $queryForm = $request->input('queryForm', []);

        $query = RolesModel::query();

        // 搜索条件
        if (!empty($queryForm['name'])) {
            $query->where('name', 'like', '%' . trim((string) $queryForm['name']) . '%');
        }

        if (array_key_exists('status', $queryForm) && $queryForm['status'] !== '' && $queryForm['status'] !== null) {
            $query->where('status', (int) $queryForm['status']);
        }

        $paginate = $query->orderBy('created_at', 'desc')
            ->paginate($pageSize);

        return $this->dataByPage($paginate);
    }

    /**
     * 保存角色
     */
    public function saveRole(Request $request)
    {
        try {
            $params = v::input($request->post(), [
                'id' => v::optional(v::stringType()->notEmpty())->setName('角色ID'),
                'name' => v::stringType()->notEmpty()->length(1, 50)->setName('角色名称'),
                'description' => v::optional(v::stringType()->length(0, 255))->setName('角色描述'),
                'status' => v::intVal()->in([0,1])->setName('状态'),
                'menu_ids' => v::optional(v::arrayType())->setName('菜单权限'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        try {
            if (isset($params['id']) && !empty($params['id'])) {
                // 编辑角色
                $role = RolesModel::find($params['id']);
                if (!$role) {
                    return $this->fail('角色不存在');
                }

                // 检查角色名是否重复（排除自己）
                $existRole = RolesModel::where('name', $params['name'])
                    ->where('id', '!=', $params['id'])
                    ->first();
                if ($existRole) {
                    return $this->fail('角色名称已存在');
                }

                $role->update([
                    'name' => $params['name'],
                    'description' => $params['description'] ?? '',
                    'status' => $params['status']
                ]);

                $message = '角色更新成功';
            } else {
                // 新增角色
                $existRole = RolesModel::where('name', $params['name'])->first();
                if ($existRole) {
                    return $this->fail('角色名称已存在');
                }

                RolesModel::create([
                    'name' => $params['name'],
                    'description' => $params['description'] ?? '',
                    'status' => $params['status']
                ]);

                $message = '角色创建成功';
            }

            return $this->success($message);
        } catch (\Exception $e) {
            return $this->fail('操作失败：' . $e->getMessage());
        }
    }

    /**
     * 删除角色
     */
    public function deleteRole(Request $request)
    {
        try {
            $params = v::input($request->post(), [
                'id' => v::stringType()->notEmpty()->setName('角色ID'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        try {
            $role = RolesModel::find($params['id']);
            if (!$role) {
                return $this->fail('角色不存在');
            }

            // 检查角色是否被管理员使用
            $isUsed = AdminsModel::where('role_id', $params['id'])->exists();
            if ($isUsed) {
                return $this->fail('该角色正在被管理员使用，无法删除');
            }

            // 删除角色菜单关联
            RolePermissionModel::where('role_id', $params['id'])->delete();

            // 删除角色
            $role->delete();

            return $this->success('角色删除成功');
        } catch (\Exception $e) {
            return $this->fail('删除失败：' . $e->getMessage());
        }
    }

    /**
     * 获取角色菜单权限
     */
    public function getRoleMenus(Request $request)
    {
        try {
            $params = v::input($request->get(), [
                'role_id' => v::stringType()->notEmpty()->setName('角色ID'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        $menuIds = RolePermissionModel::where('role_id', $params['role_id'])
            ->pluck('menu_id')
            ->toArray();

        return $this->success($menuIds);
    }

    /**
     * 保存角色权限
     */
    public function saveRolePermission(Request $request)
    {
        try {
            $params = v::input($request->post(), [
                'id' => v::stringType()->notEmpty()->setName('角色ID'),
                'menu_ids' => v::arrayType()->notEmpty()->setName('菜单权限'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        try {
            // 检查角色是否存在
            $role = RolesModel::find($params['id']);
            if (!$role) {
                return $this->fail('角色不存在');
            }

            // 检查是否为创建人角色
            if ($role->is_founder == 1) {
                return $this->fail('系统创建人角色权限不可修改');
            }

            // 删除原有权限
            RolePermissionModel::where('role_id', $params['id'])->delete();

            // 添加新权限
            if (!empty($params['menu_ids'])) {
                $roleMenus = [];
                foreach ($params['menu_ids'] as $menuId) {
                    $roleMenus[] = [
                        'id' => Uuid::uuid7()->toString(),
                        'role_id' => $params['id'],
                        'menu_id' => $menuId
                    ];
                }
                RolePermissionModel::insert($roleMenus);
            }

            return $this->success('权限设置成功');
        } catch (\Exception $e) {
            return $this->fail('操作失败：' . $e->getMessage());
        }
    }

    /**
     * 获取用户列表
     */
    public function getUsers(Request $request)
    {
        $pageSize = $request->input('pageSize', 10);
        $queryForm = $request->input('queryForm', []);

        $query = AdminsModel::with(['role' => function ($query) {
            $query->select('id', 'name');
        }]);

        // 搜索条件
        if (!empty($queryForm['username'])) {
            $query->where('username', 'like', '%' . trim((string) $queryForm['username']) . '%');
        }

        if (!empty($queryForm['real_name'])) {
            $query->where('real_name', 'like', '%' . trim((string) $queryForm['real_name']) . '%');
        }

        if (!empty($queryForm['role_id'])) {
            $query->where('role_id', (string) $queryForm['role_id']);
        }

        if (array_key_exists('status', $queryForm) && $queryForm['status'] !== '' && $queryForm['status'] !== null) {
            $query->where('status', (int) $queryForm['status']);
        }

        $paginate = $query->orderBy('created_at', 'desc')
            ->paginate($pageSize);

        return $this->dataByPage($paginate);
    }

    /**
     * 保存用户
     */
    public function saveUser(Request $request)
    {
        $payload = $request->post();
        $statusValidator = v::intVal()->in([0, 1])->setName('状态');
        $passwordValidator = v::stringType()
            ->length(6, 20)
            ->regex('/^(?=.*[A-Za-z])(?=.*\d)(?=.*[@$!%*#?&])[A-Za-z\d@$!%*#?&]+$/')
            ->setName('密码');

        try {
            // 管理员与角色主键都已经切到 UUID，这里统一按字符串校验。
            $params = v::input($payload, [
                'id' => v::optional(v::stringType()->notEmpty())->setName('用户ID'),
                'username' => v::stringType()->notEmpty()->length(4, 32)->setName('用户名'),
                'real_name' => v::stringType()->notEmpty()->length(1, 50)->setName('姓名'),
                'email' => v::optional(v::email()->length(1, 100))->setName('邮箱'),
                'role_id' => v::stringType()->notEmpty()->setName('角色ID'),
                'status' => $statusValidator,
                'password' => v::optional($passwordValidator),
            ]);

            if (empty($params['id'])) {
                v::key('password', $passwordValidator)->assert($params);
            }
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        try {
            if (!RolesModel::find($params['role_id'])) {
                return $this->fail('角色不存在');
            }

            $baseData = [
                'username' => $params['username'],
                'real_name' => $params['real_name'],
                'email' => $params['email'] ?? null,
                'role_id' => $params['role_id'],
                'status' => $params['status'],
            ];

            if (!empty($params['id'])) {
                $user = AdminsModel::find($params['id']);
                if (!$user) {
                    return $this->fail('用户不存在');
                }

                if (AdminsModel::where('username', $params['username'])->where('id', '!=', $params['id'])->exists()) {
                    return $this->fail('用户名已存在');
                }

                if (!empty($params['email']) && AdminsModel::where('email', $params['email'])->where('id', '!=', $params['id'])->exists()) {
                    return $this->fail('邮箱已存在');
                }

                if (!empty($params['password'])) {
                    $baseData['password'] = password_hash($params['password'], PASSWORD_DEFAULT);
                }

                $user->update($baseData);

                return $this->success('用户更新成功');
            }

            if (AdminsModel::where('username', $params['username'])->exists()) {
                return $this->fail('用户名已存在');
            }

            if (!empty($params['email']) && AdminsModel::where('email', $params['email'])->exists()) {
                return $this->fail('邮箱已存在');
            }

            $baseData['id'] = Uuid::uuid7()->toString();
            $baseData['password'] = password_hash($params['password'], PASSWORD_DEFAULT);

            AdminsModel::create($baseData);

            return $this->success('用户创建成功');
        } catch (\Throwable $e) {
            return $this->fail('操作失败：' . $e->getMessage());
        }
    }

    /**
     * 删除用户
     */
    public function deleteUser(Request $request)
    {
        try {
            $params = v::input($request->post(), [
                'id' => v::stringType()->notEmpty()->setName('用户ID'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        try {
            $user = AdminsModel::find($params['id']);
            if (!$user) {
                return $this->fail('用户不存在');
            }

            // 检查是否为当前登录用户
            if ($user->id == $request->admin_id) {
                return $this->fail('不能删除当前登录用户');
            }

            // 检查用户角色是否为创建人
            $role = RolesModel::find($user->role_id);
            if ($role && $role->is_founder == 1) {
                return $this->fail('不能删除系统创建人');
            }

            // 删除用户
            $user->delete();

            return $this->success('用户删除成功');
        } catch (\Exception $e) {
            return $this->fail('删除失败：' . $e->getMessage());
        }
    }

    /**
     * 更新个人信息
     */
    public function updateProfile(Request $request)
    {
        $params = $request->post();
        $adminId = $request->admin_id;
        try {
            $params = v::input($params, [
                'real_name' => v::optional(v::stringType()->length(0, 20))->setName('真实姓名'),
                'email' => v::optional(v::email()->length(1, 100))->setName('邮箱'),
                'bio' => v::optional(v::stringType()->length(0, 200))->setName('个人简介'),
            ]);
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        try {
            $admin = AdminsModel::find($adminId);
            if (!$admin) {
                return $this->fail('用户不存在');
            }

            // 检查邮箱是否重复（排除自己）
            if (!empty($params['email'])) {
                $existEmail = AdminsModel::where('email', $params['email'])
                    ->where('id', '!=', $adminId)
                    ->first();
                if ($existEmail) {
                    return $this->fail('邮箱已被其他用户使用');
                }
            }



            $admin->update([
                'real_name' => $params['real_name'] ?? $admin->real_name,
                'email' => $params['email'] ?? $admin->email,

                'bio' => $params['bio'] ?? $admin->bio
            ]);

            return $this->success('个人信息更新成功');
        } catch (\Exception $e) {
            return $this->fail('更新失败：' . $e->getMessage());
        }
    }

    /**
     * 修改密码
     */
    public function changePassword(Request $request)
    {
        $params = $request->post();
        $adminId = $request->admin_id;
        try {
            $params = v::input($params, [
                'current_password' => v::stringType()->notEmpty()->setName('当前密码'),
                'new_password' => v::stringType()->length(6, 20)->regex('/^(?=.*[A-Za-z])(?=.*\d)(?=.*[@$!%*#?&])[A-Za-z\d@$!%*#?&]+$/')->setName('新密码'),
                'confirm_password' => v::stringType()->length(6, 20)->setName('确认密码'),
            ]);
            if ($params['confirm_password'] !== $params['new_password']) {
                return $this->fail('两次输入的密码不一致');
            }
        } catch (ValidationException $e) {
            return $this->fail($e->getMessage());
        }

        try {
            $admin = AdminsModel::find($adminId);
            if (!$admin) {
                return $this->fail('用户不存在');
            }

            // 验证当前密码
            if (!password_verify($params['current_password'], $admin->password)) {
                return $this->fail('当前密码不正确');
            }

            // 检查新密码是否与当前密码相同
            if (password_verify($params['new_password'], $admin->password)) {
                return $this->fail('新密码不能与当前密码相同');
            }

            // 更新密码
            $admin->update([
                'password' => password_hash($params['new_password'], PASSWORD_DEFAULT)
            ]);

            return $this->success('密码修改成功');
        } catch (\Exception $e) {
            return $this->fail('修改失败：' . $e->getMessage());
        }
    }

    /**
     * 上传头像
     */
    public function uploadAvatar(Request $request)
    {
        $adminId = $request->admin_id;
        
        try {
            $file = $request->file('avatar');
            if (!$file) {
                return $this->fail('请选择要上传的头像文件');
            }

            // 验证文件类型
            $allowedTypes = ['image/jpeg', 'image/png', 'image/gif'];
            if (!in_array($file->getMimeType(), $allowedTypes)) {
                return $this->fail('只支持 JPG、PNG、GIF 格式的图片');
            }

            // 验证文件大小（2MB）
            if ($file->getSize() > 2 * 1024 * 1024) {
                return $this->fail('头像文件大小不能超过2MB');
            }

            // 生成文件名
            $extension = $file->getClientOriginalExtension();
            $filename = 'avatar_' . $adminId . '_' . time() . '.' . $extension;
            
            // 创建上传目录
            $uploadPath = public_path('uploads/avatars');
            if (!is_dir($uploadPath)) {
                mkdir($uploadPath, 0755, true);
            }

            // 移动文件
            $file->move($uploadPath, $filename);
            
            // 生成访问URL
            $avatarUrl = '/uploads/avatars/' . $filename;

            // 更新用户头像
            $admin = AdminsModel::find($adminId);
            if ($admin) {
                // 删除旧头像文件
                if ($admin->avatar && file_exists(public_path($admin->avatar))) {
                    unlink(public_path($admin->avatar));
                }
                
                $admin->update(['avatar' => $avatarUrl]);
            }

            return $this->success(['url' => $avatarUrl], '头像上传成功');
        } catch (\Exception $e) {
            return $this->fail('上传失败：' . $e->getMessage());
        }
    }

    private function filterMenusForList($menus, array $queryForm)
    {
        $menuMap = [];
        foreach ($menus as $menu) {
            $menuMap[(string) $menu->id] = $menu;
        }

        $matchedIds = [];
        foreach ($menus as $menu) {
            if (!$this->menuMatchesSearch($menu, $queryForm)) {
                continue;
            }

            $currentId = (string) $menu->id;
            while ($currentId !== '' && isset($menuMap[$currentId])) {
                if (isset($matchedIds[$currentId])) {
                    break;
                }

                $matchedIds[$currentId] = true;
                $parentId = (string) ($menuMap[$currentId]->parent_id ?? '0');
                if ($parentId === '0') {
                    break;
                }

                $currentId = $parentId;
            }
        }

        if (empty($matchedIds)) {
            return $menus->filter(static fn () => false)->values();
        }

        return $menus->filter(function ($menu) use ($matchedIds) {
            return isset($matchedIds[(string) $menu->id]);
        })->values();
    }

    private function menuMatchesSearch($menu, array $queryForm): bool
    {
        if (!empty($queryForm['title']) && stripos((string) ($menu->title ?? ''), trim((string) $queryForm['title'])) === false) {
            return false;
        }

        if (!empty($queryForm['name']) && stripos((string) ($menu->name ?? ''), trim((string) $queryForm['name'])) === false) {
            return false;
        }

        if (!empty($queryForm['path']) && stripos((string) ($menu->path ?? ''), trim((string) $queryForm['path'])) === false) {
            return false;
        }

        if (array_key_exists('type', $queryForm) && $queryForm['type'] !== '' && $queryForm['type'] !== null && (int) $menu->type !== (int) $queryForm['type']) {
            return false;
        }

        if (array_key_exists('status', $queryForm) && $queryForm['status'] !== '' && $queryForm['status'] !== null && (int) $menu->status !== (int) $queryForm['status']) {
            return false;
        }

        return true;
    }
}
