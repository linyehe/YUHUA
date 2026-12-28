(() => {
    const byId = id => document.getElementById(id);
    const card = byId('yh-seo');
    if (!card) return;
    const toggle = byId('yh-seo-toggle');
    const name = byId('title');
    const title = byId('yh-seo_title');
    const summary = byId('yh-seo_description');
    const editor = () => window.tinymce?.get('content');
    const clean = text => text.replace(/\s+/g, ' ').trim();
    const length = text => [...text].length;
    function render() {
        const html = editor() && !editor().isHidden() ? editor().getContent() : byId('content')?.value || '';
        const doc = new DOMParser().parseFromString(html.replace(/<[^>]+>/g,' '), 'text/html');
        const plain = clean(doc.body.textContent);
        const values = [clean(title.value) || (name.value.trim() || 'Product name') + ' — YUHUA',
            clean(summary.value) || [...plain].slice(0,160).join('')];
        ['title','description'].forEach((key,i) => {
            const limit = i ? 160 : 70;
            const count = byId('count-seo_'+key);
            const size = length(values[i]);
            count.textContent = size+' / '+limit+(size>limit?' · 建议精简':'');
            count.classList.toggle('over',size>limit);
            byId('yh-serp-'+key).textContent = values[i] || '填写英文简介后显示摘要';
        });
    }
    function expand(open) {
        byId('yh-seo-inputs').hidden = !open;
        toggle.setAttribute('aria-expanded',String(open));
        toggle.textContent = open ? '收起编辑' : '编辑 SEO';
    }
    expand(location.hash === '#yh-seo');
    window.addEventListener('hashchange',()=>{if(location.hash==='#yh-seo') expand(true);});
    toggle.onclick = () => expand(byId('yh-seo-inputs').hidden);
    [name,title,summary,byId('content')].forEach(el => el?.addEventListener('input',render));
    window.jQuery?.(document).on('tinymce-editor-init',(_,ed) => {
        if (ed.id==='content') { ed.on('input change SetContent',render); render(); }
    });
    render();
    function fill(t,s) {
        title.value=t;
        summary.value=s;
        render();
        summary.dispatchEvent(new Event('change',{bubbles:true}));
        byId('yh-suggestion').hidden=true;
        byId('yh-feedback').textContent='已填入编辑框，请保存产品。';
    }
    byId('yh-auto').onclick=()=>fill('','');
    const write=byId('yh-write');
    const status=byId('yh-feedback');
    write.onclick=async () => {
        write.disabled=true;
        byId('yh-suggestion').hidden=true;
        status.textContent='正在根据已保存且已核实的资料起草…';
        try {
            const response=await fetch(window.ajaxurl,{method:'POST',body:new URLSearchParams({
                action:'yh_product_seo',id:card.dataset.id,token:card.dataset.token
            })});
            const result=await response.json();
            if (!result.success) throw new Error(typeof result.data==='string'?result.data:'请刷新后重试。');
            byId('yh-proposed-title').textContent=result.data.title;
            byId('yh-proposed-description').textContent=result.data.description;
            byId('yh-suggestion').hidden=false;
            byId('yh-use').onclick=()=>fill(result.data.title,result.data.description);
            status.textContent='建议已生成，原文仍在编辑框中。';
        } catch (error) {
            status.textContent=error.message;
        } finally {write.disabled=false;}
    };
})();
