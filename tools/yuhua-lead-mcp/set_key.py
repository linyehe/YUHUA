"""Prompt for a YUHUA key and save it to this Windows user's credential store."""

from getpass import getpass
import os
import re
import sys

from mcp.server.mcpserver.exceptions import ToolError

from server import CREDENTIAL_NAME, workbench


if __name__ == "__main__":
    if os.name != "nt" or not sys.stdin.isatty():
        raise SystemExit("请在本机 Windows 终端运行此命令。")
    import win32cred

    key = getpass("Paste your YUHUA MCP key: ").strip()
    if not re.fullmatch(r"yhmcp_[1-9][0-9]*_[0-9a-f]{64}", key):
        raise SystemExit("密钥格式无效，请从 AI 工作台重新复制。")
    os.environ["YUHUA_MCP_API_KEY"] = key
    try:
        permissions = workbench("GET", "/capabilities")
    except ToolError as error:
        raise SystemExit(str(error)) from None
    win32cred.CredWrite({
        "Type": win32cred.CRED_TYPE_GENERIC,
        "TargetName": CREDENTIAL_NAME,
        "CredentialBlob": key,
        "Persist": win32cred.CRED_PERSIST_LOCAL_MACHINE,
    }, 0)
    enabled = [label for label, name in [
        ("查获客批次", "read_leads"), ("搜索筛选", "run_leads"), ("上传图片", "upload_images"),
        ("产品草稿", "product_drafts"), ("博客草稿", "blog_drafts"),
    ] if permissions.get(name)]
    print("已验证并保存到 Windows 凭据管理器。可用功能：" + "、".join(enabled))
