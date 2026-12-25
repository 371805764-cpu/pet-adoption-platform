# 摘要

PawHome 是一个面向动物收容所网络的 Web 宠物认领平台。系统把公开宠物目录、申请人账号、领养申请、批准后的回访记录和管理员仪表盘组合在一起。本报告记录最终系统的需求分析、数据库设计、SQL 实现、Web 架构与验证结果。逻辑数据模型包含 12 个实体和 17 个联系：3 个一对一、13 个一对多和 1 个多对多联系。物理数据模型包含 13 张表；志愿者与宠物的多对多联系通过桥表 `pet_volunteer_assignments` 实现。数据库定义 3 个视图、4 个触发器、5 个存储过程、3 个存储函数和 3 个 CHECK 约束。使用 PHP 8.3、PDO 和 Bootstrap 5 构建的 Web 应用利用这些数据库对象管理宠物信息、申请、审核、撤回、领养记录、回访、用户和 13 个 SQL 示例查询。核心并发流程通过七组自动化工作流测试验证，页面通过 HTTP 回归、SQL 查询和真实浏览器截图检查。

# 1 需求分析

## 1.1 选题与背景

城市动物收容所网络需要一个统一的地方发布待领养动物、受理和审核申请，并在领养完成后保留可靠的记录。纸质登记和电子表格难以发现重复申请、防止两个人同时领养同一只动物，也难以持续跟踪领养后的情况。PawHome 使用规范化的关系数据库和服务端渲染的 Web 应用解决这些问题。

项目完成了课程要求的六项必做功能：用户注册与登录；宠物信息的新增、查询、修改和删除；在线领养申请及申请人资料；管理员审核申请；领养后的回访记录；管理员对用户账号的控制。最终版本还包含管理员仪表盘、可搜索的领养记录目录、回访时间线、宠物照片上传、撤回待处理申请，以及 SQL 查询画廊。

## 1.2 角色与功能需求

表 1-1 角色与功能需求

| 角色 | 功能需求 |
|---|---|
| 访客 | 浏览公开宠物目录；按昵称、品种或性格搜索；按物种和可领养状态筛选；查看宠物详情和收容所信息；注册或登录。 |
| 领养人（注册用户） | 填写领养动机和居住地区，申请可领养的宠物；查看自己所有申请的状态；撤回待处理申请；编辑经过校验的个人资料；查看驳回或关闭原因。 |
| 管理员 | 查看收容所统计、待审核队列和月活跃度图；新增和编辑宠物；上传或替换照片；归档、恢复或删除符合条件的宠物；批准或驳回申请；管理领养记录和回访；冻结、解冻或删除符合条件的用户；运行 SQL 查询画廊。 |
| 系统（数据库规则） | 保留申请历史；同一用户和同一宠物最多只能有一条待处理申请；同一宠物的竞争操作必须串行化；失败的批准事务必须完整回滚；记录审计日志；保留历史领养数据。 |

用户资料保存姓名、邮箱、密码哈希、角色、账号状态，以及可选的性别、出生日期、省、市、区、电话、职业、住房类型和是否养有其他宠物。资料表单允许可选的 ENUM 字段保持未选择状态；这些值保存为 `NULL`，而不是空的非法字符串。

## 1.3 非功能需求

- **安全性。** 所有数据库写操作都使用 PDO 预处理语句；输出在写入 HTML 前进行转义。密码使用 `password_hash()` 保存，使用 `password_verify()` 校验。所有 POST 表单都有 CSRF 令牌：通用表单使用每会话令牌，宠物、用户和撤回操作则保留各自的动作专用令牌。会话 Cookie 使用 `HttpOnly` 和 `SameSite=Lax`；启用 HTTPS 时设置 `secure`。管理员页面和写操作先检查权限。
- **完整性与并发。** 外键、CHECK、唯一索引、事务和行锁共同保护领养流程。提交、撤回和审核都先锁同一行宠物记录。生成的唯一列 `pending_slot` 防止同一用户对同一宠物重复提交待处理申请，同时允许保留多条已关闭的历史申请。
- **易用性。** 界面采用响应式布局；较长的申请记录使用渐进式展开；显示状态徽章和审核意见；危险操作需要确认；图表和表格可以通过键盘聚焦。仪表盘只使用应用自身的数据库，不调用外部图表服务。
- **可维护性。** 数据库对象拆分到带编号的 SQL 脚本。`02` 可以重复执行；旧数据库使用两个明确的迁移脚本。
- **可移植性。** 验证环境为 MariaDB 10.11.20 和 PHP 8.3.38。SQL 面向 MariaDB 10.11 或 MySQL 8.0.31+；MySQL 8.0.31+ 的要求来自 `INTERSECT` 和 `EXCEPT` 示例。PowerDesigner 的 PDM 保留原始 MySQL 5.0 目标。因此 CHECK 约束在可执行的 SQL 脚本中实现，PDM 无法表达这些检查。

# 2 数据库设计

## 2.1 概念设计（CDM）

概念模型包含 **12 个实体**。原来的第 13 个实体 `pet_volunteer_assignments` 是用来表示多对多关系的桥表。它在 CDM 和 LDM 中被移除，并由 `pets` 与 `volunteers` 之间直接的 M:N 联系 `rel_pet_volunteers` 代替。PDM 仍将桥表作为第 13 张物理表保留。

表 2-1 CDM 与 LDM 中的实体

| # | 实体 | 说明 |
|---|---|---|
| 1 | users | 注册账号；角色为 `admin` 或 `user`；状态为 `active` 或 `frozen`。 |
| 2 | user_profiles | 每个用户一份资料；保存可选的个人和住房信息。 |
| 3 | shelters | 收容所，负责收留宠物并发布信息。 |
| 4 | pet_categories | 物种类别，例如狗、猫、鸟、兔子和乌龟。 |
| 5 | breeds | 属于某个类别的品种。 |
| 6 | pets | 宠物档案、健康与领养状态、照片及收容所/品种引用。 |
| 7 | adoption_applications | 用户对宠物的领养申请，包含动机和审核历史。 |
| 8 | adoption_records | 由批准的申请生成的正式领养记录。 |
| 9 | application_status_history | 每次记录申请状态变化时写入一行。 |
| 10 | follow_up_visits | 领养后的回访记录，包含日期、方式、情况和备注。 |
| 11 | volunteers | 与收容所关联的志愿者。 |
| 12 | audit_logs | 重要安全操作的应用层审计记录。 |

![图 2-1 概念数据模型（CDM）。包含 12 个实体、各实体的主标识符和 17 个联系。](figures/fig_model_cdm.png)

## 2.2 逻辑数据模型（LDM）

LDM 保留同样的 12 个实体，但列出完整属性和主标识符。它包含 **17 个联系**：3 个一对一、13 个一对多和 1 个多对多。从父方看的一对多联系，从子方看就是多对一；例如一个品种可以对应多只宠物，多只宠物可以属于同一个品种。因此模型覆盖了课程要求的一对一、一对多、多对一和多对多联系类型。

表 2-2 LDM 中的联系

| 联系 | 实体 | 基数 |
|---|---|---|
| fk_profile_user | users → user_profiles | 1:1 |
| fk_breed_category | pet_categories → breeds | 1:N |
| fk_pet_shelter | shelters → pets | 1:N |
| fk_pet_breed | breeds → pets | 1:N |
| fk_app_user | users → adoption_applications | 1:N |
| fk_app_pet_history | pets → adoption_applications | 1:N |
| fk_app_reviewer | users → adoption_applications | 1:N |
| fk_record_app | adoption_applications → adoption_records | 1:1 |
| fk_record_pet | pets → adoption_records | 1:1 |
| fk_record_adopter | users → adoption_records | 1:N |
| fk_hist_app | adoption_applications → application_status_history | 1:N |
| fk_hist_changer | users → application_status_history | 1:N |
| fk_visit_record | adoption_records → follow_up_visits | 1:N |
| fk_visit_recorder | users → follow_up_visits | 1:N |
| fk_vol_shelter | shelters → volunteers | 1:N |
| fk_log_user | users → audit_logs | 1:N |
| rel_pet_volunteers | pets ↔ volunteers | M:N |

三个一对一联系分别是：每个用户有零或一份资料；每条领养记录对应一条申请；每条领养记录对应一只宠物。后两者分别由唯一索引 `uq_record_application` 和 `uq_record_pet` 保证。M:N 联系是志愿者照看宠物的逻辑联系；PDM 将其解析为桥表 `pet_volunteer_assignments`，该表还保存角色和分配日期。

![图 2-2 逻辑数据模型（LDM）。显示全部实体、属性、主标识符和 17 个联系；模型包含直接的多对多联系。](figures/fig_model_ldm.png)

## 2.3 物理数据模型（PDM）与规范化

PDM 包含 **13 张表**和 18 个引用。其中 12 张表对应逻辑实体；第 13 张表 `pet_volunteer_assignments` 将 M:N 联系解析为复合主键 `(pet_id, volunteer_id)`，并包含描述列 `role` 和 `assigned_at`。

物理设计包含以下重要规则：

- `uq_profile_user` 保证每个用户只有一份资料。
- `uq_record_application` 和 `uq_record_pet` 保证两条领养记录的一对一约束。
- `pending_slot` 是生成列：申请状态为 `pending` 时值为 `1`，其他状态为 `NULL`。因此 `uq_pending_application (user_id, pet_id, pending_slot)` 允许同一用户对同一宠物只有一条待处理申请，同时允许任意多条已关闭的历史申请。这是物理唯一性机制，不是额外的业务属性。
- `fk_app_pet_history` 是申请到宠物之间的 RESTRICT 引用。有申请历史的宠物不能永久删除，只能由管理员归档。
- 已知出生日期时使用 `fn_age_months(birth_date)` 计算月龄；存储的 `age_months` 只是出生日期未知时的估算值。`pet_name` 已删除，昵称统一使用 `nickname`。
- `adoption_records` 有意保存 `pet_id` 和 `adopter_id`，作为批准时的历史快照；同时通过 `application_id` 关联原申请。这种受控冗余使历史报表和回访记录保持稳定。

操作数据达到第三范式：类别、品种、收容所、用户和宠物分别建表；桥表消除了多对多冗余。两处有意保留的例外是出生日期未知时的年龄估算，以及领养记录快照；它们都受到明确限制。

表 2-3 主要索引与唯一约束

| 索引 | 表 | 列 | 用途 |
|---|---|---|---|
| idx_users_role_status | users | role, status | 查找活跃管理员和冻结用户。 |
| idx_users_created | users | created_at | 注册时间统计。 |
| idx_pets_status | pets | status | 可领养状态筛选。 |
| idx_pets_shelter | pets | shelter_id, status | 收容所宠物列表。 |
| idx_pets_breed | pets | breed_id | 品种筛选。 |
| idx_pets_gender_status | pets | gender, status | 宠物目录筛选。 |
| idx_pets_nickname | pets | nickname | 昵称搜索。 |
| idx_pets_intake | pets | intake_date | 入所时间统计。 |
| idx_app_status | adoption_applications | status | 审核队列筛选。 |
| idx_app_pet | adoption_applications | pet_id, status | 查找同一宠物的竞争申请。 |
| idx_app_user | adoption_applications | user_id, submitted_at | 用户申请历史。 |
| idx_app_submitted | adoption_applications | submitted_at | 按提交时间排序。 |
| idx_hist_app | application_status_history | application_id, changed_at | 申请时间线查询。 |
| idx_visits_date | follow_up_visits | visit_date | 回访日期查询。 |
| idx_visit_record | follow_up_visits | record_id, visit_date | 每条记录的回访历史。 |
| idx_log_created | audit_logs | created_at | 审计日志时间查询。 |
| idx_log_user | audit_logs | user_id, created_at | 按用户查询审计历史。 |
| uq_profile_user | user_profiles | user_id | 每个用户一份资料。 |
| uq_pending_application | adoption_applications | user_id, pet_id, pending_slot | 每个用户对每只宠物只有一条待处理申请。 |
| uq_record_application | adoption_records | application_id | 每条批准的申请只有一条记录。 |
| uq_record_pet | adoption_records | pet_id | 每只宠物只有一条领养记录。 |

数据库还有由 MySQL/MariaDB 自动创建的主键和外键支持索引。`information_schema.STATISTICS` 在验证数据库中显示 45 条索引项。上表列出应用主要访问路径以及完整性相关的唯一约束。

SQL 中有 **3 个 CHECK 约束**：`capacity > 0`、`age_months IS NULL OR age_months < 600` 和 `weight_kg IS NULL OR weight_kg > 0`。它们在 SQL 脚本中定义。原始 PDM 的目标是 MySQL 5.0，无法把这些检查表示为模型对象；报告中明确说明 PDM 与可执行的 MariaDB/MySQL 8.0.31+ 脚本之间的这一差异。

![图 2-3 物理数据模型（PDM）。包括 12 个逻辑实体和桥表；显示全部表、列、键标记和 18 个引用。](figures/fig_model_pdm.png)

## 2.4 视图、触发器、存储过程与存储函数

**视图（3 个）。** `v_pet_details` 关联宠物、品种、类别和收容所，并在有出生日期时计算月龄。`v_application_summary` 关联申请、申请人、宠物和审核人。`v_adoption_statistics` 按收容所汇总宠物总数、可领养数、已领养数和申请数；仪表盘使用该视图。

**触发器（4 个）。**

- `trg_app_approved_set_pet_pending` 在申请状态更新后执行。申请变为批准时写入状态历史并暂时预留宠物；变为驳回时写入带驳回原因的历史记录。审核存储过程随后插入领养记录，完成批准。
- `trg_record_inserted_mark_adopted` 在领养记录插入后把宠物状态设为 `adopted`。
- `trg_user_freeze_timestamp` 在用户被冻结时设置 `frozen_at`；用户恢复活跃时清空 `frozen_at` 和 `frozen_reason`。
- `trg_app_review_timestamp` 在申请变为批准或驳回且尚无时间戳时设置 `reviewed_at`。

**存储过程（5 个）。**

- `sp_submit_application(user_id, pet_id, motivation, living_area, OUT new_id)`：开启事务，先锁宠物再锁用户；检查用户是否活跃、宠物是否可领养、是否已有领养记录；插入待处理申请。重复键处理器把第二次待处理申请转换为明确错误。
- `sp_review_application(application_id, reviewer_id, decision, comment)`：先锁宠物再锁申请；验证申请仍为待处理且审核人是活跃管理员；只接受 `approve` 或 `reject`。批准时检查申请人和宠物，更新申请，创建唯一一条领养记录，并把该宠物的其他待处理申请全部驳回并给出说明。驳回时只有在没有其他待处理申请的情况下才重新开放已预留的宠物。任何 SQL 异常都会回滚整个决定。
- `sp_approve_application(application_id, reviewer_id, comment)`：与旧客户端兼容的包装过程，调用 `sp_review_application` 的批准路径。
- `sp_withdraw_application(application_id, user_id)`：使用相同锁顺序，只更新申请人自己的待处理申请；写入撤回历史；仅当宠物没有其他待处理申请时重新开放该宠物。
- `sp_add_follow_up(record_id, visit_date, method, condition, remark, recorded_by)`：验证回访日期位于领养日期到今天之间，再插入回访记录。

**存储函数（3 个）。** `fn_shelter_available_pets(shelter_id)` 统计收容所可领养宠物数；`fn_age_months(birth_date)` 返回出生日期以来的完整月数；`fn_pet_is_adoptable(pet_id)` 只在宠物可领养时返回 1。

# 3 SQL 实现

## 3.1 DDL：建表、ALTER 约束与索引

`sql/01_create_database.sql` 创建数据库和表。主键与 UNIQUE 约束在建表语句内声明；外键和 CHECK 约束在所有被引用表存在之后用 `ALTER TABLE` 添加。索引在脚本末尾创建。脚本还用一条 `ALTER TABLE` 添加 `pending_slot` 和 `uq_pending_application`，与已有数据库的迁移一致。下面是从当前脚本中截取的示例：

```sql
CREATE TABLE pets (
    pet_id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    shelter_id      INT UNSIGNED    NOT NULL,
    breed_id        INT UNSIGNED    NULL,
    nickname        VARCHAR(80)     NOT NULL,
    birth_date      DATE            NULL,
    age_months      INT UNSIGNED    NULL,
    gender          ENUM('male','female','unknown') NOT NULL DEFAULT 'unknown',
    color           VARCHAR(60)     NULL,
    personality     VARCHAR(255)    NULL,
    weight_kg       DECIMAL(5,2)    NULL,
    health_status   ENUM('healthy','treatment','special_care') NOT NULL DEFAULT 'healthy',
    status          ENUM('available','pending','adopted','removed') NOT NULL DEFAULT 'available',
    intake_date     DATE            NOT NULL,
    description     TEXT            NULL,
    photo_url       VARCHAR(255)    NULL,
    created_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 所有表创建完成后：
ALTER TABLE pets ADD CONSTRAINT fk_pet_shelter FOREIGN KEY (shelter_id)
    REFERENCES shelters (shelter_id) ON DELETE RESTRICT ON UPDATE CASCADE;
ALTER TABLE pets ADD CONSTRAINT fk_pet_breed FOREIGN KEY (breed_id)
    REFERENCES breeds (breed_id) ON DELETE SET NULL ON UPDATE CASCADE;
ALTER TABLE pets ADD CONSTRAINT chk_pet_age CHECK (age_months IS NULL OR age_months < 600);
ALTER TABLE pets ADD CONSTRAINT chk_pet_weight CHECK (weight_kg IS NULL OR weight_kg > 0);
```

整个模式共有 18 个外键和 3 个 CHECK 约束，全部通过 `ALTER TABLE` 添加。13 张表、3 个视图、4 个触发器、5 个存储过程和 3 个函数由 `01` 与 `02` 创建。从空数据库依次执行 `01`、`02`、`03` 成功。`02` 可以重复执行而不会删除数据，因为它只删除并重建自己的视图、触发器、存储过程和函数。旧数据库使用 `sql/migrations/` 中的两个迁移脚本。

## 3.2 DML 与九类查询

`sql/04_nine_query_types.sql` 和管理员专用页面 `sql_queries.php` 共包含 **13 个示例**，覆盖全部九类要求。页面执行所选示例，显示 SQL、行数和结果。验证时 13 个示例全部执行成功，没有查询错误。

表 3-1 SQL 查询类别与示例

| # | 类型 | 示例 |
|---|---|---|
| 1 | 单表查询 | 列出所有可领养的雌性宠物。 |
| 2a | 连接查询（INNER） | 可领养宠物的品种、类别和收容所。 |
| 2b | 连接查询（OUTER） | 每只宠物及其领养记录，包括 NULL。 |
| 2c | 连接查询（SELF） | 同品种的可领养宠物两两配对。 |
| 3 | 聚合 + GROUP BY + ORDER BY | 各收容所的宠物数和体重统计。 |
| 4 | 日期时间函数 | 月龄、收容所天数、入所月份、出生年份。 |
| 5 | 子查询（非相关） | 从未收到申请的宠物。 |
| 6 | 相关子查询 | 每个收容所中等待最久的宠物。 |
| 7a | 集合运算 UNION | 已领养宠物与冻结用户。 |
| 7b | 集合运算 INTERSECT | 同时有可领养和已领养宠物的品种。 |
| 7c | 集合运算 EXCEPT | 有可领养宠物但没有已领养宠物的品种。 |
| 8 | 多表连接（5 张表） | 申请 + 申请人 + 宠物 + 收容所 + 审核人。 |
| 9 | 除法查询 | 照看过 shelter 1 每一只宠物的志愿者（双重 NOT EXISTS）。 |

除法查询使用桥表和嵌套 `NOT EXISTS`：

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

# 4 Web 应用实现

## 4.1 技术架构

表 4-1 技术栈

| 层 | 技术 |
|---|---|
| 前端 | HTML5、CSS3、JavaScript、Bootstrap 5、Bootstrap Icons。 |
| 服务端 | PHP 8.3、PDO 预处理语句、服务端渲染页面。 |
| 数据库 | MariaDB 10.11（验证版本 10.11.20）；SQL 也支持满足集合运算要求的 MySQL 8.0.31+。 |
| Web 服务器 | XAMPP 中的 Apache 2.4；验证运行时也使用 PHP 内置开发服务器。 |
| 模型 | PowerDesigner 16.5 的 CDM/LDM/PDM 文件；本报告中的图由当前模型 XML 通过 Graphviz 渲染。 |

## 4.2 目录结构

```text
pet_adoption/
├── index.php                  宠物目录、搜索与筛选
├── login.php / register.php / logout.php
├── pet_detail.php             宠物详情与申请表单
├── my_applications.php        我的申请、撤回与个人资料
├── sql_queries.php            13 个 SQL 示例及实时结果
├── admin/
│   ├── dashboard.php          收容所 KPI、活跃度图和审核队列
│   ├── pets.php               宠物 CRUD、照片、归档/恢复
│   ├── applications.php       申请审核
│   ├── records.php            可搜索的领养记录目录
│   ├── followups.php          回访时间线和新回访
│   └── users.php              用户管理、冻结/解冻
├── includes/
│   ├── db.php                 连接、会话、CSRF 和审计辅助函数
│   ├── account-form.php       登录/注册共用表单
│   ├── adoption-directory.php 领养记录目录
│   ├── pet-filters.php        目录筛选条件保持
│   ├── pet-photos.php         照片上传与清理
│   └── portrait.php           宠物照片和默认插画
└── assets/
    ├── css/                   各页面样式和全局样式
    ├── js/                    宠物管理和用户交互脚本
    └── art/                   插画与宠物图片
```

## 4.3 关键实现

**账号与个人资料。** `register.php` 校验用户名、邮箱、姓名、密码长度和两次密码；它保存密码哈希，并创建对应的用户资料行。`login.php` 校验哈希、禁止冻结账号登录、更新 `last_login_at` 并写入审计记录。个人资料表单校验长度、出生日期以及可选的 `gender` 和 `housing_type`。空的 ENUM 值转换为 `NULL`，因此新用户可以不选择这些字段就保存资料。

**宠物管理。** 管理员可以新增、编辑、查看、归档、恢复和删除符合条件的宠物。宠物只有一个显示名 `nickname`。有出生日期时，月龄由出生日期计算；数值型 `age_months` 只作为出生日期缺失时的估算值接收。照片按 JPG、PNG 或 WebP 校验（最多 10 MB、4000 万像素），以随机文件名保存到 `htdocs/uploads/pets/`，通过 `photo_url` 引用。更新照片时检查表单携带的原始照片值，避免旧编辑表单覆盖新照片。归档宠物状态变为 `removed`，其待处理申请被关闭并附说明。数据库引用 `fk_app_pet_history` 阻止删除有申请历史的宠物；应用也实现了考虑历史记录的删除路径。

**领养流程。** 五个存储过程实现完整生命周期。提交、审核和撤回使用相同锁顺序和事务。生成列 `pending_slot` 上的唯一索引保证每个用户对每只宠物只能有一条待处理申请。`sp_review_application` 批准时创建唯一一条领养记录；申请触发器写历史，记录触发器把宠物标记为已领养。其他待处理申请被驳回并给出统一说明。驳回和撤回只在没有待处理申请时重新开放宠物。因此旧页面的并发操作只会得到状态错误，不会产生不一致数据。

**记录与回访。** `admin/records.php` 提供可搜索的已领养记录目录，包括领养人、日期、回访次数和最近一次回访。`admin/followups.php` 显示回访时间线，可新增包含日期、方式、情况和备注的回访。回访日期被限制在领养日期到今天之间。这些页面使用 `adoption_records` 中的 `pet_id` 和 `adopter_id` 快照字段，历史数据保持稳定。

**管理员仪表盘。** `admin/dashboard.php` 聚合现有表和 `v_adoption_statistics` 视图。收容所选择器限定 KPI、宠物构成、活跃事件和最旧的待处理申请范围。活跃度图分别按入所日期、申请提交日期和领养日期统计事件，避免连接无关事件集导致计数倍增。仪表盘没有新增表，也不调用外部图表服务。

**安全控制。** PDO 预处理语句防止 SQL 注入；输出通过公共 `e()` 转义。所有 POST 表单都有 CSRF 令牌。通用每会话令牌缺失或错误时返回 HTTP 400；宠物、用户和撤回的动作专用令牌用 `hash_equals()` 校验，失败时提示并重定向。管理员页面使用 `require_admin()`，申请人页面使用当前会话用户。`audit_logs` 记录登录、注册、资料修改、申请提交/撤回、审核决定、宠物变更、用户管理和新增回访。照片路径在提供或删除文件前必须匹配应用生成的随机文件名模式。

## 4.4 挑战与解决方案

- **联系建模。** 原来 18 个联系全部是一对多。最终模型增加三个一对一联系，并增加 `pets` 与 `volunteers` 之间直接的多对多联系。桥表只出现在 PDM 中，用于物理实现。LDM 中被复制的旧联系细节被移除，避免 M:N 两端仍指向旧实体的属性。
- **重复申请与竞争审核。** 只靠 PHP 检查在并发下不安全。最终设计使用生成列 `pending_slot` 和 `uq_pending_application`，提交、审核和撤回存储过程都先锁宠物行。所有状态变化在一个事务中完成。
- **历史记录与删除。** 删除宠物不能让过去的申请或领养记录失去意义。`fk_app_pet_history` 使用 RESTRICT，应用通过归档、恢复和仅删除没有关联历史的宠物来处理。`adoption_records` 保留宠物和领养人的历史快照，供回访使用。
- **照片与旧表单。** 照片上传使用 MIME 检查、像素限制、随机文件名和未使用文件清理。过期的宠物编辑表单携带原始照片值；如果编辑期间照片被修改，保存会被拒绝。
- **月龄与重复名称。** 原来的 `pet_name` 与 `nickname` 重复，已删除。`age_months` 只保留为出生日期未知时的估算；只要能取得出生日期，界面就按月计算月龄。
- **数据库管理系统差异。** `INTERSECT` 和 `EXCEPT` 需要 MySQL 8.0.31+ 或 MariaDB 10.11。报告、README、SQL 文件头和文档统一使用这些最低版本。原始 PDM 目标是 MySQL 5.0，不支持模型级 CHECK；因此本报告把 CHECK 明确为 SQL-only，并给出实际数量和用途。
- **安全加固。** 原表单没有公共 CSRF 令牌。最终应用为通用表单增加每会话令牌，为宠物、用户和撤回动作保留专用令牌，并增加会话 Cookie 标志。注册和资料更新也写入审计记录。

# 5 系统测试与部署

## 5.1 启动方式

1. 启动 XAMPP 的 Apache（80 端口）和 MySQL/MariaDB（3306 端口）。
2. 将 `htdocs/` 复制到 `C:\xampp\htdocs\pet_adoption\`。
3. 用 phpMyAdmin 或 `mysql` 客户端依次导入 `sql/01_create_database.sql`、`02_views_indexes_triggers_procedures.sql` 和 `03_sample_data.sql`。
4. 打开 `http://localhost/pet_adoption/index.php`。
5. 演示账号：管理员 `admin / admin123`；领养人 `linda_chen / 123456`。

照片上传还需要 PHP Fileinfo 以及可写的 `htdocs/uploads/pets/` 目录。README 说明了上传和升级步骤。验证用数据库来自便携式 MariaDB 10.11.20 实例，应用使用 PHP 8.3.38。

## 5.2 验证结果

表 5-1 最终系统的验证内容

| 检查 | 执行内容 | 结果 |
|---|---|---|
| SQL 建库 | 在全新数据库中导入 01 → 02 → 03，然后重新执行 02 | 通过 |
| PHP 语法 | 对所有 PHP 文件执行 `php -l` | 通过 |
| 领养并发 | `tests/workflow.py`：重复提交、竞争批准、撤回/批准竞争、重试、回滚、冻结申请人和最后一次驳回重新开放 | 7/7 组通过 |
| HTTP 回归 | 公开页面；后台页面；无 CSRF 被拒绝；宠物创建/删除；空 ENUM 资料保存；提交申请；撤回令牌；注册与审计 | 31/31 项通过 |
| SQL 画廊 | 以管理员身份执行全部 13 个查询示例 | 13/13 返回结果，0 错误 |
| 示例数据 | 重置后：16 只宠物、6 个用户、6 条申请 | 可用于演示 |

并发测试使用一次性随机数据库和两个并行客户端。七组分别是：所有权/重复撤回/历史；重试与撤回竞争批准；重复提交/重试/多个申请人；并发批准与自动关闭其他申请；插入领养记录失败后的回滚；冻结申请人以及最后一次驳回重新开放；提交竞争批准。HTTP 回归使用正在运行的应用和同一 PDO/SQL 模式；它验证了没有 CSRF 令牌的请求返回 400，带有效令牌的请求可以完成操作。

仓库还包含 `tests/pet_management.py` 和 `tests/adopter_journey.py`，它们用 Playwright 测试浏览器界面。本验证主机没有安装 Playwright，因此没有执行这两个脚本；上述 SQL/工作流测试和 HTTP/截图检查已执行。5.3 节的浏览器截图取自正在运行的应用。

## 5.3 界面截图

![图 5-1 首页：宠物目录、搜索、物种筛选、可领养状态筛选和宠物卡片。](figures/fig_ui_home.png)

![图 5-2 宠物详情和可领养宠物的申请表单（已登录领养人）。](figures/fig_ui_pet_detail.png)

![图 5-3 我的申请：状态历史、审核意见和申请详情。](figures/fig_ui_my_applications.png)

![图 5-4 管理员仪表盘：收容所 KPI、月度活跃度、宠物构成、审核队列和收容所比较。](figures/fig_ui_dashboard.png)

![图 5-5 宠物管理：列表筛选、状态、月龄和管理员操作。](figures/fig_ui_admin_pets.png)

![图 5-6 申请审核队列，包含申请人资料信息和批准/驳回操作。](figures/fig_ui_admin_applications.png)

![图 5-7 SQL 查询画廊：日期时间示例及实时结果行。](figures/fig_ui_sql_query.png)

# 6 总结与展望

最终的 PawHome 数据库和应用满足课程的主要要求。数据模型包含 12 个逻辑实体、13 张物理表、课程要求的全部四类联系、3 个一对一联系、LDM 中直接的多对多联系以及 PDM 中的桥表。SQL 提供 3 个视图、4 个触发器、5 个存储过程、3 个函数、3 个 CHECK 约束和较完整的索引集合。Web 应用支持用户管理、宠物 CRUD、完整的申请—审核—领养—回访生命周期、仪表盘、可搜索的领养记录目录、SQL 查询画廊，以及必需的安全和审计控制。

验证表明数据库可以从空库正确建立，应用页面可以正常运行，13 个 SQL 示例全部可执行，并发测试全部通过。最终报告也记录了之前没有充分体现的设计决定：修正后的 1:1/M:N 联系、`pending_slot` 唯一性机制、`fk_app_pet_history` 删除策略、月龄估算规则，以及 SQL 与 PDM 在 CHECK 上的归属差异。

后续可以增加审核结果和回访提醒的邮件或站内通知、更丰富的数据导出和分析、定时备份，以及更多浏览器自动化测试。仓库已有 Playwright 测试脚本；在具备浏览器运行环境后可以加入持续集成。

# 附录 A 数据库脚本清单

表 A-1 数据库脚本与迁移文件

| 文件 | 内容 |
|---|---|
| sql/01_create_database.sql | 数据库、13 张表、主键、UNIQUE 约束、用 ALTER 添加的外键和 CHECK、索引，以及 pending_slot 和唯一约束。 |
| sql/02_views_indexes_triggers_procedures.sql | 3 个视图、4 个触发器、5 个存储过程、3 个存储函数。 |
| sql/03_sample_data.sql | 示例数据：4 个收容所、6 个用户、16 只宠物、6 条申请及相关历史和领养记录。 |
| sql/04_nine_query_types.sql | 九类查询的 13 个示例。 |
| sql/migrations/001_pending.sql | 为旧数据库增加 pending_slot 和 uq_pending_application。 |
| sql/migrations/002_pet_history.sql | 把旧的级联宠物引用替换为 fk_app_pet_history RESTRICT。 |

# 附录 B PowerDesigner 模型

源模型为 `models/PetAdoption.cdm`、`models/PetAdoption.ldm` 和 `models/PetAdoption.pdm`，使用 PowerDesigner 格式。CDM 和 LDM 包含 12 个实体和 17 个联系；PDM 包含 13 张表和 18 个引用。PDM 的原始目标 DBMS 是 MySQL 5.0；可执行 SQL 面向 MariaDB 10.11 或 MySQL 8.0.31+，因为 `INTERSECT` 和 `EXCEPT` 需要该版本。

本报告中的三张模型图由当前模型 XML 通过 Graphviz 渲染，不是复制自旧的 PowerDesigner 截图。在 PowerDesigner 中打开 LDM 时，如果看不到多对多联系，需要在 Model Options 中勾选 `Allow n-n relationships`；LDM 显示多对多联系需要这个选项。PDM 保留解析后的桥表和物理唯一约束。报告、模型和脚本保持一致：`pet_name` 已删除，`age_months` 仅作为出生日期未知时的估算保留，待处理申请约束和领养记录约束均已包含。
