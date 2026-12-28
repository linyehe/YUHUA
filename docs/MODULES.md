# YUHUA 外贸获客与项目协作平台

## 前端接手

先按 [本地 WordPress 启动说明](../local/wordpress/README.md) 启动开发站。使用本地示例数据，打开首页和产品目录，修改模板后检查桌面与手机显示。

| 功能 | 代码入口 |
| --- | --- |
| 首页与介绍页 | [页面路由](../src/themes/yuhua-editorial/handoff/site.php)、[首页](../src/themes/yuhua-editorial/handoff/home.php)、[样式](../src/themes/yuhua-editorial/handoff/template.css) |
| 产品筛选 | [目录交互](../src/themes/yuhua-editorial/catalogue.js)、[目录样式](../src/themes/yuhua-editorial/catalogue.css) |
| 后台资源位 | [首页设置](../src/plugins/yuhua-manager/admin.php) 维护文案、图片和排序，主题负责展示 |
| 产品与询盘 | [产品数据](../src/plugins/yuhua-manager/products.php)、[询盘处理](../src/plugins/yuhua-manager/inquiries.php) |
| AI 客户搜索 | [搜索任务](../src/plugins/yuhua-manager/acquisition-jobs.php)、[线索发现](../src/plugins/yuhua-manager/lead-screening-discovery.php) |
| API 与 MCP | [WordPress 路由](../src/plugins/yuhua-lead-mcp/yuhua-lead-mcp.php)、[内容接口](../src/plugins/yuhua-lead-mcp/content.php)、[Python 客户端](../tools/yuhua-lead-mcp/server.py) |
| 项目管理和知识库 | [Flask 服务](../src/project-manager/app.py)、[Jinja 页面](../src/project-manager/templates/)、[静态资源](../src/project-manager/static/) |

## 两人协作

前端同事从 main 创建 frontend/功能名 分支。后台与接口开发使用 backend/功能名 分支。提交合并请求时附上受影响的页面和验证结果。涉及表单字段或接口参数变更时，两人共同核对调用方与保存逻辑。

