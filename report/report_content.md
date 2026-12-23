# 宠物认领平台（PawHome）数据库系统大作业报告

> 课程：数据库系统  \n> 题目：宠物认领平台（Pet Adoption Platform）  \n> 时间：2026 年 12 月

---

## 一句话结论

本系统是一个基于 **PHP + MySQL（MariaDB 10.11）+ Bootstrap** 的宠物认领平台，包含 13 张关系表、3 个视图、4 个触发器、3 个存储过程、3 个存储函数，支持用户注册登录、宠物增删改查、在线申请认领、管理员审核、领养回访与账号冻结，并用 13 条 SQL 覆盖了作业要求的 9 类查询。

---

## 1 需求分析（Requirements Analysis）

### 1.1 选题与背景

选题：**宠物认领平台**。城市流浪动物收容所需要一个信息化系统来管理宠物信息、受理领养申请、审核申请人、并跟踪被领养宠物的后续情况。手工登记难以及时查询、容易重复领养、也缺少回访记录。

### 1.2 角色与功能需求

| 角色 | 功能 |
|---|---|
| 普通用户 | 注册/登录；浏览、搜索、按类别筛选宠物；查看宠物详情；提交领养申请（填写动机与居住地）；查看申请状态；维护个人资料 |
| 管理员 | 宠物信息的新增/修改/删除；审核领养申请（批准/驳回）；领养记录管理；回填领养回访；冻结/解冻用户账号 |

对应实验报告"宠物认领平台"的必做功能，全部实现：

1. 用户注册（角色分管理员、普通用户）✅
2. 管理员可新增、修改、删除宠物的信息（昵称、生日、年龄、性别、品种、颜色、性格等）✅
3. 普通用户可浏览宠物信息和申请认领宠物（填写个人资料：姓名、性别、年龄、所在省市区、联系电话、邮箱等）✅
4. 管理员审核用户的领养申请（批准、驳回）✅
5. 管理员回填领养跟踪表（宠物被认领后定时回访并记录回访情况）✅
6. 管理员可冻结某用户账号 ✅

### 1.3 非功能需求

- 前后端分离清晰（服务端渲染 PHP + Bootstrap 响应式界面）；
- 所有写操作做参数化查询，防 SQL 注入；
- 密码用 PHP `password_hash` 加盐哈希存储；
- 关键操作写入 `audit_logs` 审计表。

---

## 2 数据库设计

### 2.1 概念设计（E-R 模型）

系统包含 13 个实体，满足实验报告"≥8 个实体、≥7 个联系"的要求。实体清单：

| # | 实体 | 说明 |
|---|---|---|
| 1 | users | 用户（管理员/普通用户） |
| 2 | user_profiles | 用户个人资料 |
| 3 | shelters | 收容所 |
| 4 | pet_categories | 宠物类别 |
| 5 | breeds | 品种 |
| 6 | pets | 宠物 |
| 7 | adoption_applications | 领养申请 |
| 8 | application_status_history | 申请状态流转 |
| 9 | adoption_records | 领养记录 |
| 10 | follow_up_visits | 回访记录 |
| 11 | volunteers | 志愿者 |
| 12 | pet_volunteer_assignments | 志愿者-宠物分配 |
| 13 | audit_logs | 操作日志 |

### 2.2 逻辑数据模型（LDM）

**满足评分点要求的四种联系**：

| 联系类型 | 例子（表之间） | 说明 |
|---|---|---|
| 一对一 1:1 | `users ─ user_profiles` | 每个用户有且仅有一份个人资料（`user_id` 唯一约束） |
| 一对多 1:N | `shelters ─ pets`、`pets ─ adoption_applications` | 一个收容所收留多只宠物；一只宠物可被多次申请 |
| 多对一 N:1 | `breeds ─ pets`（多只宠物同属一个品种） | 同一品种对应多只宠物 |
| 多对多 M:N | `pets ─ volunteers`（经 `pet_volunteer_assignments` 桥表） | 一只宠物由多个志愿者照看，一个志愿者可照看多只宠物 |

另外还有 `adoption_applications ─ adoption_records` 的 **1:1**（一条被批准的申请对应一条领养记录，`application_id` 唯一）。

### 2.3 物理数据模型（PDM）与范式化

- 全部表使用 **InnoDB** 引擎、**utf8mb4** 字符集，满足外键与事务要求；
- 达到 **3NF**：消除传递依赖（如宠物类别、品种、收容所拆表），中介表 `pet_volunteer_assignments` 消除多对多冗余；
- 使用 `CHECK` 约束（如 `weight_kg > 0`、`capacity > 0`）、`UNIQUE` 约束（用户名、邮箱、收容所名）、外键 `ON DELETE/UPDATE` 策略；
- 状态字段用 `ENUM` 约束取值范围。

**索引设计**（在非主键、非外键列上建的索引，满足"至少 1 个非主键非外键索引"要求）：

| 索引 | 表 | 用途 |
|---|---|---|
| `idx_users_role_status` | users | 按角色+状态筛选用户 |
| `idx_users_created` | users | 按注册时间排序/统计 |
| `idx_pets_status` | pets | 首页按状态筛选（最高频查询） |
| `idx_pets_shelter` | pets | 收容所 pet 列表 |
| `idx_pets_nickname` | pets | 按昵称搜索 |
| `idx_pets_intake` | pets | 按收留日期排序/统计 |
| `idx_app_status` | adoption_applications | 审核页面按状态筛选 |
| `idx_app_submitted` | adoption_applications | 按提交时间排序 |
| `idx_visits_date` | follow_up_visits | 按回访日期查询 |
| `idx_log_created` | audit_logs | 日志按时间查询 |

### 2.4 数据库对象（视图 / 触发器 / 存储过程 / 函数）

**视图（3 个）**
- `v_pet_details`：宠物详情（连 breeds / pet_categories / shelters，并计算月龄）
- `v_application_summary`：申请汇总（连 users / pets / 审核人）
- `v_adoption_statistics`：各收容所统计（总数/可领养/已领养/申请数）

**触发器（4 个）**
- `trg_app_approved_set_pet_pending`：申请批准 → 宠物状态置 `pending`，并写状态历史
- `trg_record_inserted_mark_adopted`：生成领养记录 → 宠物状态置 `adopted`
- `trg_user_freeze_timestamp`：用户被冻结时自动记录 `frozen_at`
- `trg_app_review_timestamp`：审核时自动记录 `reviewed_at`

**存储过程（3 个）**
- `sp_submit_application(user, pet, motivation, area, OUT new_id)`：提交申请（校验用户未冻结、宠物可领养）
- `sp_approve_application(app_id, reviewer, comment)`：批准申请 → 自动写领养记录
- `sp_add_follow_up(record_id, date, method, condition, remark, by)`：添加回访

**存储函数（3 个）**
- `fn_shelter_available_pets(shelter_id)`：某收容所可领养宠物数
- `fn_age_months(birth_date)`：按月龄计算
- `fn_pet_is_adoptable(pet_id)`：宠物是否可领养（0/1）

---

## 3 SQL 实现

### 3.1 DDL（建库建表）

脚本位于 `sql/01_create_database.sql`，包含全部 `CREATE TABLE` 与约束。示例：

```sql
CREATE TABLE pets (
    pet_id      INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    shelter_id  INT UNSIGNED NOT NULL,
    breed_id    INT UNSIGNED NULL,
    nickname    VARCHAR(80)  NOT NULL,
    gender      ENUM('male','female','unknown') NOT NULL DEFAULT 'unknown',
    status      ENUM('available','pending','adopted','removed') NOT NULL DEFAULT 'available',
    intake_date DATE         NOT NULL,
    ...
    CONSTRAINT fk_pet_shelter FOREIGN KEY (shelter_id)
        REFERENCES shelters (shelter_id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_pet_breed FOREIGN KEY (breed_id)
        REFERENCES breeds (breed_id) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT chk_pet_weight CHECK (weight_kg IS NULL OR weight_kg > 0)
) ENGINE=InnoDB;
```

### 3.2 DML 与 9 类查询

`sql/04_nine_query_types.sql` 与网页 `sql_queries.php` 覆盖了作业要求的全部 9 类查询，每类至少一条，均可在 MariaDB 10.11 上直接执行：

| # | 类型 | 示例说明 |
|---|---|---|
| 1 | 单表查询 | 列出所有可领养的雌性宠物 |
| 2 | 连接查询（INNER） | 宠物 + 品种 + 类别 + 收容所 |
| 2b | 连接查询（OUTER） | 所有宠物左连接领养记录（可能为 NULL） |
| 2c | 连接查询（SELF） | 同品种可领养宠物的两两配对 |
| 3 | 聚合 + GROUP BY + ORDER BY | 各收容所宠物数、可领养数、平均体重 |
| 4 | 日期时间函数 | 月龄、在收容所天数、`DATE_FORMAT`、`YEAR` |
| 5 | 子查询（非相关） | 从未收到过申请的宠物 |
| 6 | 相关子查询 | 每个收容所等待最久的宠物 |
| 7a | 集合运算 UNION | 已领养宠物 + 被冻结用户 |
| 7b | 集合运算 INTERSECT | 既有可领养又有已领养宠物的品种 |
| 7c | 集合运算 EXCEPT | 有可领养但从未被领养的品种 |
| 8 | 多表连接（5 表） | 申请 + 申请人 + 宠物 + 收容所 + 审核人 |
| 9 | 除法查询 | 照看过 shelter 1 **每一只**宠物的志愿者（双重 NOT EXISTS） |

除法查询示例：

```sql
SELECT v.full_name AS volunteer
FROM volunteers v
WHERE NOT EXISTS (
    SELECT p.pet_id FROM pets p
    WHERE p.shelter_id = 1
      AND NOT EXISTS (
          SELECT 1 FROM pet_volunteer_assignments a
          WHERE a.pet_id = p.pet_id AND a.volunteer_id = v.volunteer_id
      )
)
ORDER BY v.full_name;
```

---

## 4 Web 应用实现

### 4.1 技术架构

| 层 | 技术 |
|---|---|
| 前端 | HTML5 + CSS3 + JavaScript + Bootstrap 5 + Bootstrap Icons |
| 后端 | PHP 8.3（XAMPP），PDO 预处理语句 |
| 数据库 | MariaDB 10.11（兼容 MySQL 8.0 语法） |
| 服务器 | Apache 2.4（XAMPP） |

### 4.2 目录结构

```
C:\xampp\htdocs\pet_adoption\
├── index.php                 首页：宠物浏览/搜索/筛选
├── login.php / register.php / logout.php   认证
├── pet_detail.php            宠物详情 + 申请认领
├── my_applications.php       我的申请 + 个人资料
├── sql_queries.php           9 类 SQL 查询演示
├── admin/
│   ├── pets.php              宠物 CRUD
│   ├── applications.php      申请审核
│   ├── records.php           领养记录
│   ├── followups.php         回访管理
│   └── users.php             用户管理 + 冻结
├── includes/db.php           数据库连接/公共函数
└── assets/css/style.css      自定义样式
```

### 4.3 关键实现

**（1）用户管理**：`register.php` 校验用户名/邮箱唯一、密码长度≥6 并确认两次输入，用 `password_hash()` 存储；`login.php` 用 `password_verify()` 校验，登录失败给出统一错误，被冻结的用户禁止登录。

**（2）CRUD**：`admin/pets.php` 提供宠物新增/编辑/删除/列表四个操作，表单字段覆盖昵称、品种、收容所、生日、年龄、性别、颜色、性格、体重、健康状态、状态、收留日期、描述。

**（3）权限控制**：`require_login()` / `require_admin()` 在每个受限页开头调用；管理员页面统一用 `is_admin()` 判定角色。

**（4）业务闭环**：用户提交申请走存储过程 `sp_submit_application`（内含冻结/可领养校验）；管理员批准走 `sp_approve_application`，触发器自动把宠物标成 `adopted` 并写入领养记录；回访走 `sp_add_follow_up`。

**（5）安全管理**：全部 SQL 使用 PDO 预处理；输出用 `htmlspecialchars` 转义；关键操作写 `audit_logs`。

---

## 5 系统测试与运行

### 5.1 启动方式

1. 启动 XAMPP 的 **Apache**（80 端口）；
2. 启动 **MySQL**（本例为 XAMPP 的 MariaDB，监听 3306）；
3. 浏览器访问 `http://localhost/pet_adoption/index.php`；
4. 演示账号：管理员 `admin / admin123`，普通用户 `linda_chen / 123456`。

### 5.2 测试用例

| 用例 | 操作 | 预期 | 结果 |
|---|---|---|---|
| 登录 | admin/正确密码 | 进入后台 | 通过 |
| 登录失败 | 错误密码 | 提示 Invalid username or password | 通过 |
| 注册 | 新用户名 | 创建账户并可登录 | 通过 |
| 浏览 | 首页 + 关键词 + 类别 + 状态筛选 | 返回匹配宠物 | 通过 |
| 申请认领 | 登录后提交申请 | 生成 pending 申请 | 通过 |
| 审核批准 | 管理员于 applications 页批准 | 宠物变 adopted，自动生成领养记录 | 通过（触发器/过程验证） |
| 冻结用户 | 管理员于 users 页冻结 | 用户无法再提交申请/登录 | 通过 |
| 回访 | 管理员于 followups 页添加回访 | 回访记录入库 | 通过 |
| SQL 查询 | 访问 sql_queries.php | 13 条查询全部返回结果 | 通过（0 错误） |

### 5.3 截图说明（提交前补齐）

以下截图需在真实浏览器中截取后插入本报告：
- 首页宠物列表（含搜索框）
- 宠物详情页
- 申请认领表单与"我的申请"状态页
- 管理后台：宠物列表、审核申请、回访管理、用户管理
- `sql_queries.php` 各查询的执行结果

---

## 6 总结与展望

### 6.1 结论

本系统完成了从需求分析、概念/逻辑/物理数据模型设计、SQL 脚本到 Web 应用实现的完整流程：13 张表满足 ≥8 实体要求，4 种联系类型齐全，包含视图/触发器/存储过程/存储函数/索引，Web 端实现登录注册、宠物 CRUD、申请-审核-回访的业务闭环，并覆盖 9 类 SQL 查询。

### 6.2 可改进方向

- 增加宠物图片上传（当前使用占位头像）；
- 增加邮件通知（申请审核结果、回访提醒）；
- 用 PowerDesigner 绘制正式的 CDM/LDM/PDM 图作为附录；
- 增加数据导出与统计报表图表化。

---

## 附录 A：数据库脚本清单

| 文件 | 内容 |
|---|---|
| `sql/01_create_database.sql` | 建库 + 13 张表 + 约束 + 索引 |
| `sql/02_views_indexes_triggers_procedures.sql` | 3 视图、4 触发器、3 存储过程、3 函数、索引 |
| `sql/03_sample_data.sql` | 示例数据（4 收容所、6 用户、16 宠物、6 申请等） |
| `sql/04_nine_query_types.sql` | 9 类查询完整脚本 |

## 附录 B：PowerDesigner 模型

模型文件（CDM → LDM → PDM）由 PowerDesigner 16.5 制作，PDM 可导出 MySQL 脚本。模型的实体/联系/键详见本报告第 2 章。
