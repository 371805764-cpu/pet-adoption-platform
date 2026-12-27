# Prompt: 从零在全新环境把仓库跑起来并打开网页

> 用法：把下面「==== 以下内容整段复制给 agent ====」之间的内容整段贴给 agent（或作为任务指令）。

==== 以下内容整段复制给 agent ====

你有一台全新的机器（可能没有任何相关软件）。请仅通过读取 GitHub 仓库
`https://github.com/371805764-cpu/pet-adoption-platform` 的内容，把里面的
**PawHome 宠物认领平台**（PHP + MySQL/MariaDB + Bootstrap 的课程大作业）在本机跑起来，
并最终打开网页 `http://localhost/pet_adoption/index.php` 确认可用。

## 背景（先读仓库，不要凭记忆）

- 先 `git clone`（或下载 zip）该仓库，然后阅读根目录的 `README.md` 和以下文件，理解结构：
  - `htdocs/`：Web 应用源码（PHP 入口 `htdocs/index.php`，公共代码在 `htdocs/includes/`，后台在 `htdocs/admin/`）
  - `sql/01_create_database.sql`、`02_views_indexes_triggers_procedures.sql`、`03_sample_data.sql`、`04_nine_query_types.sql`
  - `models/`：PowerDesigner 模型（CDM/LDM/PDM），不是运行时需要的
  - `report/`：报告与模型图，不是运行时需要的
- 数据库连接配置在 `htdocs/includes/db.php` 顶部，当前是：
  `DB_HOST='127.0.0.1'`、`DB_PORT=3306`、`DB_NAME='pet_adoption'`、`DB_USER='root'`、`DB_PASS=''`
  （如果你本机 MySQL 的 root 有密码，或端口不是 3306，改这里。）

## 目标（可验收）

1. 本机有一个 Apache（或其它 PHP Web 服务器）在 **80 端口** 提供 `htdocs/` 的内容，
   访问路径是 `/pet_adoption/`（即 `htdocs` 要放到 Web 根目录下的 `pet_adoption/` 目录）。
2. 本机 MySQL/MariaDB 在 **3306 端口** 运行，存在 `pet_adoption` 库、13 张表、3 视图、
   4 触发器、5 存储过程、3 存储函数，并且有示例数据。
3. 浏览器访问 `http://localhost/pet_adoption/index.php` 返回 HTTP 200，页面标题是
   `Find Your New Best Friend | PawHome`，并能看到宠物列表（示例数据里有 16 只宠物）。
4. 登录页 `http://localhost/pet_adoption/login.php` 能用演示账号登录成功：
   管理员 `admin / admin123`，普通用户 `linda_chen / 123456`。

## 推荐路线（Windows + XAMPP）

1. 安装 **XAMPP**（含 Apache + PHP 8 + MySQL/MariaDB）。
2. 启动 XAMPP 控制面板里的 **Apache** 和 **MySQL**（Apache 用 80 端口，MySQL 用 3306）。
3. 把仓库的 `htdocs/` 整个目录复制到 `C:\xampp\htdocs\pet_adoption\`。
   （确保最终是 `C:\xampp\htdocs\pet_adoption\index.php`）
4. 导入 SQL，**必须按顺序**（01 建库建表 → 02 视图/触发器/过程/函数 → 03 示例数据；
   04 只是查询示例，可导可不导）：
   ```bash
   cd <仓库目录>
   mysql -h127.0.0.1 -P3306 -uroot --default-character-set=utf8mb4 < sql/01_create_database.sql
   mysql -h127.0.0.1 -P3306 -uroot --default-character-set=utf8mb4 < sql/02_views_indexes_triggers_procedures.sql
   mysql -h127.0.0.1 -P3306 -uroot --default-character-set=utf8mb4 < sql/03_sample_data.sql
   ```
   - Windows 上 `mysql` 通常在 `C:\xampp\mysql\bin\mysql.exe`。
   - 若 root 有密码，加 `-p` 并输入密码，同时改 `htdocs/includes/db.php` 的 `DB_PASS`。
   - 02 脚本里有 `DELIMITER //` 的触发器/存储过程，必须用 `mysql` 命令行或 phpMyAdmin 的
     SQL 导入（不能简单用普通 GUI 单条执行）。
   - 也可以改用 phpMyAdmin 图形界面导入（http://localhost/phpmyadmin → Import）。
5. 验证：
   ```bash
   curl -s -o /dev/null -w "%{http_code}\n" http://localhost/pet_adoption/index.php   # 期望 200
   curl -s http://localhost/pet_adoption/index.php | grep -o "<title>[^<]*</title>"    # 期望含 PawHome
   ```
   再在浏览器打开 `http://localhost/pet_adoption/index.php`。

## 其它环境的替代做法（Windows/Linux/Mac 均可）

- 如果用 **Linux**：装 `apache2`（或 nginx） + `php` + `php-mysql` + `mysql-server/mariadb-server`，
  把 `htdocs/` 放到 web root 下的 `pet_adoption/`，用上面的同样三条 SQL 导入即可。
- 如果不想装 Apache，可以用 PHP 内置服务器临时跑：
  ```bash
  cd <仓库目录>
  php -S 127.0.0.1:8080 -t .        # 然后访问 http://127.0.0.1:8080/htdocs/index.php
  ```
  但注意：这要求代码里的路径能对上；推荐还是按上面放到 web 根 `pet_adoption/` 下。
- 用 MariaDB 也可（仓库 SQL 同时兼容 MySQL 8.0 与 MariaDB 10.11）。

## 注意 / 排错

- **端口冲突**：如果 80 或 3306 已被占用（比如你本机另有 MySQL 占用 3306），
  要么停掉占用者，要么改端口并同步修改 `htdocs/includes/db.php`（3306）和 Apache 监听端口（80）——改端口后访问地址也相应变化。
- **Apache 不会自动启动**：每次开机/重启后要重新在 XAMPP 控制面板点 Apache 的 Start。
- **不要修改报告/模型文件**，这个任务只需要让网页跑起来。
- 这是一份课程作业，示例数据全部是虚构的；数据库 root 空密码仅用于本地演示。
- 完成后请报告：你用的环境（OS + 软件版本）、导入 SQL 的结果（表数量/示例数据条数）、
  首页与登录的 HTTP 结果截图或文字说明。
