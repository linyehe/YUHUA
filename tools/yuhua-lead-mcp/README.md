# YUHUA 工作台 MCP 客户端 V2

在自己的电脑解压，安装 Python 3.11 以上版本。创建虚拟环境并执行以下命令。

```powershell
python -m venv .venv
.venv/Scripts/python.exe -m pip install -r requirements.txt
.venv/Scripts/python.exe set_key.py
```

在本机密钥管理提示框中填入账号专属密钥。已有登记沿用原登记。首次接入时使用 Codex MCP 设置，名称 yuhua-workbench，命令选虚拟环境 Python 的完整路径，参数为本目录 server.py 的完整路径。下载包不含凭据。验证时先调用 get_workbench_capabilities。

可用工具按权限返回。先用 list_lead_batches 查看历史，start_acquisition_search 创建后台任务时指定市场、产品、批次名称、目标与一次性请求 UUID。重试沿用原 UUID，get_acquisition_job 查询进度，list_acquisition_companies 读取候选，get_acquisition_metrics 查询周报。get_acquisition_queue 及 generate_acquisition_drafts 需要专门授权。审批和投递由后台员工完成。其余工具和素材目录沿用工作台说明。


## 工具与权限

| 工具 | 用途 | 所需权限 |
|---|---|---|
| start_acquisition_search | 异步搜索，重试沿用 UUID | 获客运行 |
| get_acquisition_job | 查看自己的任务 | 获客读取 |
| list_acquisition_companies | 分页查看候选和证据 | 获客读取 |
| get_acquisition_queue | 人工选中的公司编号与渠道 | yh_acq_read_queue |
| generate_acquisition_drafts | 创建草稿 | yh_acq_generate_drafts 及获客运行 |
| get_acquisition_metrics | 查看站点本周报表 | 获客读取 |

按操作员实际权限使用。后台员工完成人工入队、邮件审批、最终投递确认及询盘确认。客户端包只包含程序、依赖清单和说明。密钥保存在各自电脑的凭据管理器中。
