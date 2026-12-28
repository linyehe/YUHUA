(() => {
  'use strict';
  const root = document.documentElement;
  const reducedQuery = matchMedia('(prefers-reduced-motion: reduce)');
  const assets = JSON.parse(document.getElementById('yuhua-assets')?.textContent || '{}');
  const hero = document.querySelector('.hero');
  const menuButton = document.querySelector('.menu-toggle');
  const menu = document.querySelector('.mobile-menu');
  const menuLabels = ({ar:['فتح القائمة','إغلاق القائمة'], zh:['展开导航','收起导航']})[root.lang.split('-')[0]] || ['Open navigation','Close navigation'];
  const languages = document.querySelector('.language-switch');
  const categories = [...document.querySelectorAll('.product-nav')];
  function expandCategories(group, open) {
    group.querySelector('.family-toggle').setAttribute('aria-expanded', String(open));
    group.querySelector('.product-subnav').hidden = !open;
  }
  categories.forEach(group => {
    const desktop = Boolean(group.closest('.desktop-nav'));
    const toggle = group.querySelector('.family-toggle');
    toggle.addEventListener('click', () => expandCategories(group, toggle.getAttribute('aria-expanded') !== 'true'));
    group.addEventListener('pointerenter', e => {
      if (desktop && e.pointerType === 'mouse') expandCategories(group, true);
    });
    group.addEventListener('pointerleave', e => {
      if (desktop && e.pointerType === 'mouse' && !group.matches(':focus-within')) expandCategories(group, false);
    });
    group.addEventListener('focusout', e => {
      if (!group.contains(e.relatedTarget)) expandCategories(group, false);
    });
    group.addEventListener('keydown', e => {
      if (e.key === 'Escape' && !group.querySelector('.product-subnav').hidden) {
        e.stopPropagation();
        expandCategories(group, false);
        toggle.focus();
      }
    });
  });
  document.addEventListener('pointerdown', e => {
    categories.forEach(group => { if (!group.contains(e.target)) expandCategories(group, false); });
    if (languages && !languages.contains(e.target)) languages.open = false;
  });
  languages?.addEventListener('keydown', e => {
    if (e.key === 'Escape' && languages.open) {
      languages.open = false;
      languages.querySelector('summary').focus();
      e.stopPropagation();
    }
  });
  languages?.querySelectorAll('a').forEach(link => { link.hash = location.hash; });
  function closeMenu() {
    if (!menuButton) return;
    categories.forEach(group => expandCategories(group, false));
    menuButton.setAttribute('aria-expanded', 'false'); menuButton.setAttribute('aria-label', menuLabels[0]); menu.hidden = true;
  }
  menuButton?.addEventListener('click', () => {
    const open = menuButton.getAttribute('aria-expanded') === 'true';
    menuButton.setAttribute('aria-expanded', String(!open)); menuButton.setAttribute('aria-label', menuLabels[open ? 0 : 1]); menu.hidden = open;
  });
  document.addEventListener('keydown', event => { if (event.key === 'Escape') closeMenu(); });
  menu?.querySelectorAll('a').forEach(link => link.addEventListener('click', closeMenu));
  function openHash() {
    const id = location.hash.slice(1);
    const target = document.getElementById(id);
    if (target?.tagName === 'DETAILS') target.open = true;
  }
  document.querySelectorAll('a[href*="#"]').forEach(link => link.addEventListener('click', () => {
    const url = new URL(link.href); const target = document.getElementById(url.hash.slice(1));
    if (target?.tagName === 'DETAILS') target.open = true;
  }));
  window.addEventListener('hashchange', openHash); openHash();
  const carousel = document.querySelector('.home-carousel');
  if (carousel) {
    const slides = Array.from(carousel.querySelectorAll('.banner-slide'));
    const dots = Array.from(carousel.querySelectorAll('[data-banner-index]'));
    const track = carousel.querySelector('.banner-track');
    const status = carousel.querySelector('.banner-status');
    let activeSlide = 0;
    let swipeStart = null;

    function showBanner(index, announce = true) {
      activeSlide = (index + slides.length) % slides.length;
      track.style.transform = `translateX(-${activeSlide * 100}%)`;
      slides.forEach((slide, position) => {
        const active = position === activeSlide;
        slide.inert = !active;
        slide.setAttribute('aria-hidden', String(!active));
      });
      dots.forEach((dot, position) => {
        if (position === activeSlide) dot.setAttribute('aria-current', 'true');
        else dot.removeAttribute('aria-current');
      });
      carousel.classList.toggle('carousel-dark', slides[activeSlide].classList.contains('banner-dark'));
      if (announce) status.textContent = slides[activeSlide].getAttribute('aria-label');
    }

    carousel.classList.add('carousel-ready');
    carousel.querySelector('.banner-controls').hidden = false;
    carousel.querySelector('[data-banner-prev]').addEventListener('click', () => showBanner(activeSlide - 1));
    carousel.querySelector('[data-banner-next]').addEventListener('click', () => showBanner(activeSlide + 1));
    dots.forEach((dot, index) => dot.addEventListener('click', () => showBanner(index)));
    carousel.addEventListener('keydown', event => {
      if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') return;
      event.preventDefault();
      showBanner(activeSlide + (event.key === 'ArrowRight' ? 1 : -1));
    });
    carousel.addEventListener('pointerdown', event => {
      if (event.button !== 0 || event.target.closest('a, button')) return;
      swipeStart = {x: event.clientX, y: event.clientY};
      carousel.setPointerCapture(event.pointerId);
    });
    carousel.addEventListener('pointerup', event => {
      if (!swipeStart) return;
      const distance = event.clientX - swipeStart.x;
      const vertical = event.clientY - swipeStart.y;
      swipeStart = null;
      if (Math.abs(distance) > 60 && Math.abs(distance) > Math.abs(vertical) * 1.2) {
        showBanner(activeSlide + (distance < 0 ? 1 : -1));
      }
    });
    carousel.addEventListener('pointercancel', () => { swipeStart = null; });
    showBanner(0, false);
  }
  if (!hero) return;

  const clamp = value => Math.max(0, Math.min(1, value));
  const easeOut = value => 1 - (1-value)**3;
  const reduced = () => reducedQuery.matches;
  let mobile = false, width = innerWidth, height = innerHeight, scale = 1;
  let lenis = !reduced() && window.Lenis ? new window.Lenis({duration:1.15,smoothWheel:true}) : null;
  const productionDialog = document.querySelector('#production-dialog');
  const productionVideo = productionDialog?.querySelector('video');
  const productionOpen = document.querySelector('[data-production-open]');
  productionOpen?.addEventListener('click', event => {
    if (!productionDialog?.showModal) return;
    event.preventDefault();
    productionDialog.showModal();
    document.body.classList.add('production-open');
    lenis?.stop();
    productionDialog.querySelector('.production-error').hidden = true;
    productionVideo.play().catch(() => {
      productionDialog.querySelector('.production-error').hidden = false;
    });
  });
  productionDialog?.addEventListener('close', () => {
    productionVideo.pause();
    document.body.classList.remove('production-open');
    lenis?.start();
    productionOpen.focus();
  });
  reducedQuery.addEventListener('change', () => { if (lenis) { lenis.destroy(); lenis=null; } location.reload(); });
  const trackPath = document.getElementById('hero-track');
  const points = [[1760,250],[1560,320],[1365,380],[1207,420],[1033,446],[846,442],[660,412],[440,396],[225,387],[65,366],[-130,330],[-330,280]];
  let d=`M${points[0].join(',')}`;
  for(let i=0;i<points.length-1;i++){
    const p0=points[Math.max(0,i-1)],p1=points[i],p2=points[i+1],p3=points[Math.min(points.length-1,i+2)];
    d+=` C${p1[0]+(p2[0]-p0[0])/6},${p1[1]+(p2[1]-p0[1])/6} ${p2[0]-(p3[0]-p1[0])/6},${p2[1]-(p3[1]-p1[1])/6} ${p2.join(',')}`;
  }
  trackPath.setAttribute('d',d);
  const length=trackPath.getTotalLength(), samples=Array.from({length:601},(_,i)=>trackPath.getPointAtLength(length*i/600));
  function pointAt(distance) {
    const n=((distance%length)+length)%length/length*600;
    const a=Math.floor(n), t=n-a, b=Math.min(a+1,600);
    return {x:samples[a].x+(samples[b].x-samples[a].x)*t,y:samples[a].y+(samples[b].y-samples[a].y)*t};
  }
  const cells=[['cardsA','0% 0%'],['cardsA','100% 0%'],['cardsB','0% 0%'],['cardsA','0% 100%'],['cardsB','100% 0%'],['cardsA','100% 100%'],['cardsB','0% 100%'],['cardsB','100% 100%']];
  const count=Math.round(length/186), spacing=length/count;
  const cards=Array.from({length:count},(_,i)=>{
    const el=document.createElement('div'),cell=cells[i%cells.length];
    el.className='track-card';el.style.backgroundImage=`url("${assets.products[i % assets.products.length]}")`;el.style.backgroundPosition="center";
    document.querySelector('.card-track').append(el);
    return {el,index:i,delay:0};
  });
  const supply=document.querySelector('.supply-scene'),box=document.querySelector('.supply-box'),sentence=document.querySelector('.supply-sentence');
  const gallery=document.querySelector('.gallery-scene'),galleryHeading=document.querySelector('.gallery-heading'),finale=document.querySelector('.gallery-finale');
  const posters=Array.from(document.querySelectorAll('.gallery-poster'));
  const process=document.querySelector('.process-section'),processFrame=document.querySelector('.process-frame'),processPath=document.querySelector('.process-draw');
  const pathLength=processPath.getTotalLength(), stops=[.13,.27,.63,.86];
  const nodes=Array.from(document.querySelectorAll('.process-node')),steps=Array.from(document.querySelectorAll('.process-step'));
  const list=document.querySelector('.process-steps'),rail=document.querySelector('.mobile-rail i');
  const ribbon=document.querySelector('.process-ribbon'),loader=document.querySelector('.page-loader'),loaderPath=loader?.querySelector('path');
  const bust=document.querySelector('.hero-bust');
  processPath.style.strokeDasharray=pathLength;
  processPath.style.strokeDashoffset=reduced()?0:pathLength;
  nodes.forEach((node,i)=>{const p=processPath.getPointAtLength(stops[i]*pathLength);node.style.left=p.x+'px';node.style.top=p.y+'px';});
  if(!reduced()) root.classList.add('motion-ready');

  let travel=0, previous=0, introTime=null, loaderTime=null, loaderStarted=false, dirty=true;
  let geometry={};
  function resize() {
    width=innerWidth;height=innerHeight;mobile=width<1100||width/height<=1.15;
    scale=Math.min(width/1440,height/785);
    root.style.setProperty('--hero-scale',scale);
    root.style.setProperty('--hero-height',785*scale+'px');
    root.style.setProperty('--mobile-scale',width/1060);
    root.style.setProperty('--su',Math.min(width/(mobile?620:1440),height/900)+'px');
    root.style.setProperty('--gallery-scale',Math.min(width/1440,height/900)*1.25);
    root.style.setProperty('--process-scale',width/1440);
    if(mobile){root.style.setProperty('--mobile-text-height',document.querySelector('.hero-text').offsetHeight+'px');}
    const y=scrollY;
    geometry={supplyTop:supply.getBoundingClientRect().top+y,supplyHeight:supply.offsetHeight,galleryTop:gallery.getBoundingClientRect().top+y,galleryHeight:gallery.offsetHeight,processTop:process.getBoundingClientRect().top+y,processHeight:process.offsetHeight,listTop:list.getBoundingClientRect().top+y,listHeight:list.offsetHeight,sentenceWidth:sentence.scrollWidth};
    dirty=true;
  }
  window.addEventListener('resize',resize,{passive:true});
  window.addEventListener('scroll',()=>{dirty=true;},{passive:true});
  const observer=new IntersectionObserver(entries=>entries.forEach(entry=>{if(entry.isIntersecting){entry.target.classList.add('revealed');observer.unobserve(entry.target);}}),{threshold:.2});
  document.querySelectorAll('.reveal').forEach(el=>observer.observe(el));
  function entrances(now) {
    cards.slice().sort((a,b)=>pointAt(b.index*spacing+travel).x-pointAt(a.index*spacing+travel).x).forEach((card,i)=>card.delay=i*80);
    introTime=now;
    if(reduced()) return;
    const options={duration:1000,easing:'cubic-bezier(.2,.7,.2,1)',fill:'both'};
    document.querySelectorAll('.hero .line>span').forEach((el,i)=>el.animate([{transform:'translateY(105%)'},{transform:'translateY(0)'}],{...options,delay:i*90}));
    [document.querySelector('.hero-copy'),document.querySelector('.hero-cta')].forEach((el,i)=>el.animate([{opacity:0,transform:'translateY(14px)'},{opacity:1,transform:'translateY(0)'}],{...options,duration:900,delay:250+i*90}));
  }
  function startLoader(){if(loaderStarted) return;loaderStarted=true;loaderTime=performance.now();if(reduced()){loader?.remove();entrances(loaderTime);}}
  const imageReady=bust.complete?Promise.resolve():new Promise(resolve=>{bust.addEventListener('load',resolve,{once:true});bust.addEventListener('error',resolve,{once:true});});
  bust.addEventListener('error',()=>hero.classList.add('asset-failed'),{once:true});
  if(bust.complete&&!bust.naturalWidth) hero.classList.add('asset-failed');
  Promise.all([document.fonts.ready,imageReady]).then(()=>{resize();startLoader();});
  setTimeout(startLoader,2500);

  function sceneProgress(top,sceneHeight) {return clamp((scrollY-top)/Math.max(1,sceneHeight-height));}
  function updateScroll() {
    const p=sceneProgress(geometry.supplyTop,geometry.supplyHeight), su=Math.min(width/(mobile?620:1440),height/900);
    if(!reduced()){
      box.style.transform=`translateZ(${-165*su}px) rotateY(${-p*270}deg)`;
      const w=geometry.sentenceWidth;sentence.style.transform=`translateX(${-w*.5+p*(w*.5-.02*width)-.02*width}px)`;
    }
    document.querySelector('.scene-progress i').style.transform=`scaleX(${p})`;
    const gp=sceneProgress(geometry.galleryTop,geometry.galleryHeight),cam=gp*3500;
    posters.forEach(el=>{const z=Number(el.dataset.z)+cam;el.style.transform=`translate(-50%,-50%) translate3d(${el.dataset.x}px,${el.dataset.y}px,${Math.min(z,860)}px)`;el.style.opacity=z>520?0:z>300?1-(z-300)/220:clamp((z+2400)/500);});
    const fk=easeOut(clamp((gp-.7)/.22));
    finale.style.opacity=reduced()?1:fk;finale.style.transform=`scale(${.6+.4*fk})`;
    const finaleVisible=reduced()||fk>.7;finale.style.pointerEvents=finaleVisible?'auto':'none';finale.inert=!finaleVisible;
    galleryHeading.style.opacity=reduced()?1:1-clamp(gp/.3);
    let pp=1;
    if(mobile){
      const top=geometry.listTop-scrollY,bottom=top+geometry.listHeight;
      const remaining=document.documentElement.scrollHeight-height-scrollY;
      pp=clamp((Math.max(.6*height,bottom-remaining)-top)/geometry.listHeight);
      rail.style.transform=`scaleY(${reduced()?1:pp})`;
      steps.forEach(step=>step.classList.toggle('active',reduced()||(step.offsetTop+10)/geometry.listHeight<=pp));
      ribbon.style.transform='';
    }else{
      // Local process progress ensures the line completes as the process scene exits,
      // even though the required company information follows this reference scene.
      pp=clamp((.62*height-(geometry.processTop-scrollY))/Math.max(1,geometry.processHeight-.38*height));
      processPath.style.strokeDashoffset=pathLength*(1-pp);
      nodes.forEach((node,i)=>node.classList.toggle('active',reduced()||pp>=stops[i]));
      steps.forEach((step,i)=>step.classList.toggle('active',reduced()||pp>=stops[i]-.02));
      ribbon.style.transform=`translate3d(0,${(pp-.3)*-140}px,0) rotate(${(pp-.3)*10}deg)`;
    }
  }
  function frame(now) {
    lenis?.raf(now);
    const dt=Math.min(previous?(now-previous)/1000:0,.05);previous=now;
    if(!reduced()&&document.visibilityState==='visible') travel+=130*dt;
    if(loaderStarted&&loaderTime!==null&&!reduced()){
      const k=clamp((now-loaderTime)/420),e=k<.5?4*k*k*k:1-(-2*k+2)**3/2;
      const side=100*(1-e),mid=Math.min(100,side+22*Math.sin(Math.PI*e));
      if(loaderPath)loaderPath.setAttribute('d',`M0,0 H100 V${side} Q50,${2*mid-side} 0,${side} Z`);
      if(now-loaderTime>=260&&introTime===null)entrances(now);
      if(k===1){loader?.remove();loaderTime=null;}
    }
    cards.forEach(card=>{
      const distance=card.index*spacing+travel,p=pointAt(distance),p2=pointAt(distance+6);
      // Reverse the path's leftward tangent to keep artwork upright.
      const angle=Math.atan2(p.y-p2.y,p.x-p2.x)*180/Math.PI;
      const k=reduced()?1:introTime===null?0:easeOut(clamp((now-introTime-card.delay)/300));
      card.el.style.transform=`translate(${p.x-80}px,${p.y-99}px) rotate(${angle}deg) scale(${.82+.18*k})`;
      card.el.style.opacity=k;
    });
    if(dirty){updateScroll();dirty=false;}
    requestAnimationFrame(frame);
  }
  resize();requestAnimationFrame(frame);
})();
