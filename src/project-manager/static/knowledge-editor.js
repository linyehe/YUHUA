(() => {
  const compose = document.querySelector(".knowledge-compose");
  const editor = document.getElementById("knowledge-editor");
  const picker = document.getElementById("knowledge-image-picker");
  const fallback = document.getElementById("knowledge-fallback");
  const status = document.getElementById("knowledge-editor-status");
  const form = compose.closest("form");
  const save = form.querySelector('button[type="submit"]');
  const limit = 100;
  const imageTypes = {
    "image/jpeg": "jpg", "image/png": "png", "image/webp": "webp", "image/gif": "gif",
  };
  let caret;
  let uploads = 0;

  compose.hidden = false;
  fallback.hidden = true;

  function report(message) {
    status.textContent = message;
    status.hidden = !message;
  }

  function insert(nodes, position = caret) {
    const range = position && editor.contains(position.commonAncestorContainer)
      ? position : document.createRange();
    if (range !== position) {
      range.selectNodeContents(editor);
      range.collapse(false);
    }
    const fragment = document.createDocumentFragment();
    fragment.append(...nodes);
    range.deleteContents();
    range.insertNode(fragment);
    range.setStartAfter(nodes.at(-1));
    range.collapse(true);
    editor.focus();
    const selection = window.getSelection();
    selection.removeAllRanges();
    selection.addRange(range);
    caret = range.cloneRange();
  }

  document.addEventListener("selectionchange", () => {
    const selection = window.getSelection();
    if (selection.rangeCount && editor.contains(selection.getRangeAt(0).commonAncestorContainer)) {
      caret = selection.getRangeAt(0).cloneRange();
    }
  });

  async function uploadImages(files, position) {
    const accepted = Array.from(files).filter(file => file.type in imageTypes || /\.(jpg|jpeg|png|webp|gif)$/i.test(file.name));
    if (!accepted.length) {
      report("请选择 JPG、PNG、WebP 或 GIF 图片。");
      return;
    }
    if (accepted.length + editor.querySelectorAll("[data-image-id], .knowledge-uploading").length > limit) {
      report(`一份文档最多插入 ${limit} 张图片。`);
      return;
    }

    const placeholders = accepted.map(() => {
      const marker = document.createElement("span");
      marker.className = "knowledge-uploading";
      marker.contentEditable = "false";
      marker.textContent = "正在上传图片…";
      return marker;
    });
    insert(placeholders, position);
    uploads += accepted.length;
    save.disabled = true;
    report("正在上传图片，请稍候。");

    const errors = [];
    for (const [index, file] of accepted.entries()) {
      const marker = placeholders[index];
      try {
        if (file.size > 10 * 1024 * 1024) throw new Error("每张图片最多 10 MB。");
        const data = new FormData();
        data.set("csrf", form.elements.csrf.value);
        const filename = /\.(jpg|jpeg|png|webp|gif)$/i.test(file.name)
          ? file.name : `图片.${imageTypes[file.type]}`;
        data.set("image", file, filename);
        const response = await fetch(compose.dataset.uploadUrl, {method: "POST", body: data});
        const result = await response.json().catch(() => null);
        if (!response.ok || !result?.id) throw new Error(result?.error || "上传失败，请重新插入图片。");
        const image = document.createElement("img");
        image.className = "knowledge-inline-image";
        image.src = result.url;
        image.alt = "正文图片";
        image.dataset.imageId = result.id;
        image.contentEditable = "false";
        image.draggable = false;
        marker.className = "knowledge-image-node";
        marker.replaceChildren(image);
      } catch (error) {
        marker.remove();
        errors.push(error.message);
      } finally {
        uploads -= 1;
      }
    }
    save.disabled = uploads > 0;
    report(errors.length ? [...new Set(errors)].join(" ") : "图片已插入。");
  }

  document.getElementById("knowledge-insert-image").addEventListener("click", () => picker.click());
  picker.addEventListener("change", () => {
    if (picker.files.length) uploadImages(picker.files);
    picker.value = "";
  });
  editor.addEventListener("paste", event => {
    event.preventDefault();
    const files = Array.from(event.clipboardData.files);
    if (files.length) {
      uploadImages(files);
    } else {
      const text = event.clipboardData.getData("text/plain").replace(/\r\n?/g, "\n");
      if (text) insert([document.createTextNode(text)]);
    }
  });
  editor.addEventListener("dragover", event => {
    if (event.dataTransfer.types.includes("Files")) event.preventDefault();
  });
  editor.addEventListener("drop", event => {
    event.preventDefault();
    if (!event.dataTransfer.files.length) return;
    const range = document.caretRangeFromPoint?.(event.clientX, event.clientY);
    uploadImages(event.dataTransfer.files, range || caret);
  });

  form.addEventListener("submit", event => {
    if (uploads) {
      event.preventDefault();
      return;
    }
    const parts = [];
    function appendText(text) {
      if (typeof parts.at(-1) === "string") parts[parts.length - 1] += text;
      else parts.push(text);
    }
    function isBlock(node) {
      return node?.nodeName === "DIV" || node?.nodeName === "P";
    }
    function read(container) {
      let previous;
      for (const node of container.childNodes) {
        if (previous && (isBlock(previous) || isBlock(node))) appendText("\n");
        if (node.nodeType === Node.TEXT_NODE) appendText(node.textContent);
        else if (node.nodeName === "IMG" && node.dataset.imageId) parts.push(Number(node.dataset.imageId));
        else if (node.nodeName === "BR" && container.childNodes.length > 1) appendText("\n");
        else if (node.nodeType === Node.ELEMENT_NODE) read(node);
        previous = node;
      }
    }
    read(editor);
    form.elements.body_parts.value = JSON.stringify(parts);
    form.elements.body.value = parts.filter(part => typeof part === "string").join("");
  });
})();
