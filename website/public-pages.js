import fs from 'node:fs';

const origin = 'https://lawqik.com';
const read = file => fs.readFileSync(new URL(file, import.meta.url), 'utf8');
const guides = JSON.parse(read('service-guides.json'));
const policies = {
  '/privacy/': 'privacy-policy',
  '/terms/': 'terms-and-conditions',
  '/refund-policy/': 'refund-and-cancellation-policy',
};
const hubs = {
  'instant-legal-advice': 'Instant legal advice', 'written-advice': 'Written legal advice',
  'document-review': 'Document review', 'legal-drafting': 'Legal drafting',
  'ai-lawyer': 'AI legal information', 'business-services': 'Business services',
};
const staticUrls = ['/', '/services/', ...Object.keys(hubs).map(k => `/services/${k}/`),
  '/lawyers/', '/qa/', '/bns-bnss-search/', '/ask-a-free-question/', '/app/', '/register-lawyer/', '/contact/', '/grievance/', ...Object.keys(policies)];
const esc = value => String(value ?? '').replaceAll('&','&amp;').replaceAll('<','&lt;').replaceAll('>','&gt;')
  .replaceAll('"','&quot;').replaceAll("'",'&#39;');
const text = value => String(value ?? '').replace(/\s+/g,' ').trim();
const idOK = id => /^[1-9]\d*$/.test(String(id));
const fail = status => { throw Object.assign(new Error('Public page unavailable'), { status }); };
const anchor = (url, label) => `<a href="${esc(url)}">${esc(label)}</a>`;
const nav = items => `<nav class="container next-links" aria-label="Related pages">${items.join('')}</nav>`;
const links = items => `<div class="directory-links">${items.join('')}</div>`;
const service = slug => `/services/${slug}/`;
const serviceLink = slug => anchor(service(slug), hubs[slug] || guides[slug]?.title || slug);
const profile = id => `/lawyers/${id}/`;
function question(post) {
  const slug = text(post.title).normalize('NFKD').toLowerCase()
    .replace(/\p{M}/gu, (mark, index, source) => /[a-z]/.test(source[index - 1] || '') ? '' : mark)
    .replace(/[^\p{L}\p{N}\p{M}]+/gu, '-')
    .replace(/^-+|-+$/g, '');
  const shortSlug = Array.from(slug).slice(0, 80).join('').replace(/-+$/, '');
  return `/qa/${post.id}/${encodeURIComponent(shortSlug || 'question')}/`;
}
const canonical = path => `<link rel="canonical" href="${origin}${esc(path)}">`;
const documentHead = (path,title,description) => `<title>${esc(title)} | LawQik</title>
  <meta name="description" content="${esc(text(description).slice(0,160))}">
  ${canonical(path)}`;

function page(path,title,description,body,scripts=[]) {
  return `<!doctype html><html lang="en"><head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
  ${documentHead(path,title,description)}
  <link rel="icon" href="/assets/img/favicon.svg"><link rel="stylesheet" href="/assets/css/style.css">
  ${['app',...scripts].map(name => `<script src="/assets/js/${name}.js" defer></script>`).join('\n')}
  </head><body><a class="skip-link" href="#main">Skip to content</a>
  <div id="site-header"></div><main id="main">${body}</main><div id="site-footer"></div></body></html>`;
}
function hero(title,description,parent) {
  return `<section class="page-hero"><div class="container guide-copy">
  <nav class="breadcrumbs" aria-label="Breadcrumb">${anchor('/','Home')} ${parent ? ' / '+parent : ''}</nav>
  <h1>${esc(title)}</h1><p class="lead">${esc(description)}</p></div></section>`;
}

// Requests are anonymous. Never forward the visitor's cookies or Authorization header.
async function get(api,route) {
  const result = await fetch(new URL('/api/v1'+route, api), {signal:AbortSignal.timeout(10000), redirect:'error'});
  if (result.status===404) return null;
  if (!result.ok) fail(503);
  const json=await result.json();
  if (!json.success || !json.data) fail(503);
  return json.data;
}
async function catalogue(api) {
  const data=await get(api,'/apps/client/contacts');
  if (!Array.isArray(data?.custom_services)) fail(503);
  const seen=new Set();
  const liveIds=new Set(data.custom_services.map(s=>s?.public_id));
  return data.custom_services.filter(s=>s?.title && /^[A-Za-z0-9_-]+$/.test(s.public_id || '')).map(s=>{
    const key=Object.keys(guides).find(k=>guides[k].publicId===s.public_id) ||
      Object.keys(guides).find(k=>!liveIds.has(guides[k].publicId) && guides[k].title.toLowerCase()===s.title.trim().toLowerCase());
    const slug=key && !seen.has(key) ? key : 'specialist/'+s.public_id;
    seen.add(slug);
    return {...s,slug,path:service(slug)};
  });
}
const isListed = p => idOK(p.id) && p.verification_status==='approved' && !!p.is_active;
async function records(api,kind,all=false) {
  const lawyers=kind==='lawyers';
  const route=lawyers?'/lawyers/search?per_page=100':'/community/public-posts?per_page=20';
  const rows=[];
  for(let n=1; ; n++){
    const result=await get(api,route+'&page='+n);
    if (!lawyers && result === null && n === 1) return rows;
    if(!Array.isArray(result?.data)) fail(503);
    rows.push(...result.data.filter(x=>lawyers?isListed(x):idOK(x.id)));
    if(!all || !(lawyers ? result.links?.next : result.next_page_url)) return rows;
    if(!result.data.length || n>=2500) fail(503);
  }
}
const codeRoot = '/bns-bnss-search/';
const acts = {
  bns: {name:'Bharatiya Nyaya Sanhita', pdf:'https://i4c.mha.gov.in/theme/resources/actRule/BNS%202023.pdf'},
  bnss: {name:'Bharatiya Nagarik Suraksha Sanhita', pdf:'https://www.ncrb.mha.gov.in/uploads/SankalanPortal/DownloadPDF/BNSS2023.pdf'},
};
const actPath = act => codeRoot + act + '/';
const sectionPath = (act, number) => actPath(act) + 'section-' + number + '/';
async function sections(api) {
  const titles = await get(api, '/community/code-index');
  if (!Array.isArray(titles)) fail(503);
  return titles.map(title => {
    const match = /^(bnss?) Section ([1-9]\d{0,3}[a-z]?)$/i.exec(title);
    if (!match) fail(503);
    const act = match[1].toLowerCase(), number = match[2].toLowerCase();
    return {title, act, number, path:sectionPath(act,number)};
  }).sort((a,b) => a.number.localeCompare(b.number,'en',{numeric:true}));
}
function actDirectory(act, entries) {
  const title = act.toUpperCase() + ' sections';
  const rows = entries.filter(row => row.act === act);
  if (!rows.length) fail(404);
  return page(actPath(act),title,acts[act].name + ' • Browse all published sections by number.',
    hero(title,acts[act].name,anchor(codeRoot,'BNS/BNSS Search')) +
    '<section class="container section-sm"><div class="section-grid">' +
    rows.map(row=>anchor(row.path,row.title)).join('') + '</div></section>', ['public-page']);
}
function sectionPage(act,number,data) {
  const title = act.toUpperCase() + ' Section ' + number.toUpperCase();
  if (data?.title !== title || !data.body?.trim()) fail(404);
  const subject = text(data.body.split(/\n\s*\n|—/)[0]).replace(/\.$/,'');
  const name = subject && subject.length <= 120 ? title + ' – ' + subject : title;
  return page(sectionPath(act,number),name,title + ' • ' + text(data.body),
    hero(name,acts[act].name,anchor(actPath(act),act.toUpperCase()+' sections')) +
    '<article class="container guide-copy section-sm"><p class="published-body">' + esc(data.body) +
    '</p><p>' + anchor(acts[act].pdf,'View the government PDF') + '</p></article>' +
    nav([anchor(codeRoot,'Search another section'),anchor(actPath(act),'All '+act.toUpperCase()+' sections'),
      anchor('/ask-a-free-question/','Ask a free legal question')]), ['public-page']);
}
async function sitemap(api) {
  const [services,people,posts,codes]=await Promise.all([catalogue(api),records(api,'lawyers',true),records(api,'qa',true),sections(api)]);
  const paths=new Set([...staticUrls,...codes.flatMap(c=>[actPath(c.act),c.path]),...services.map(s=>s.path),...people.map(p=>profile(p.id)),...posts.map(p=>question(p))]);
  if(paths.size>50000) fail(503);
  return `<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n${[...paths].map(path=>`  <url><loc>${origin}${esc(path)}</loc></url>`).join('\n')}\n</urlset>`;
}
function servicePage(item,items) {
  const guide=guides[item.slug]?.title.toLowerCase()===item.title.trim().toLowerCase()?guides[item.slug]:null;
  const description=item.description || guide?.intro || item.title;
  const fee=Number(item.total_minor);
  const price=fee>0?new Intl.NumberFormat('en-IN',{style:'currency',currency:'INR'}).format(fee/100):'Check the current fee below';
  const fields=(item.fields || []).map(f=>f.label).filter(Boolean);
  const related=(guide?.related || ['business-services','legal-drafting','instant-legal-advice'])
    .filter(key=>key!=='written-advice' && (hubs[key] || items.some(s=>s.slug===key))).map(serviceLink);
  const booking=read('services/business-services/index.html').split('<div class="booking-card is-sticky" id="businessCard">')[1]
    .split('</form>')[0].replace('<form id="bizForm"',`<form id="bizForm" data-service-id="${esc(item.public_id)}"`)
    .replace('Tell us about your business','Request this service').replace('Pick a service on the left to get started.','Checking availability…')
    .replace(/<div id="bizFields">[\s\S]*?<div class="price-box"/,'<div id="bizFields"></div><div class="price-box"')
    .replace('Select a service to see the fee','Service fee').replace('Choose a service to continue','Checking availability');
  const content=`${hero(item.title,description,anchor('/services/','Legal services'))}
    <section class="section-sm"><div class="container service-layout"><article class="guide-body">
    <span class="eyebrow">${esc(item.expertise || 'Specialist service')}</span>
    <p><strong>Service fee · ${esc(price)}</strong></p>
    ${guide?`<p>${esc(guide.intro)}</p><h2>${esc(guide.topic)}</h2><p>${esc(guide.details)}</p>
    <h2>Example request</h2><blockquote>${esc(guide.example)}</blockquote>
    <h2>${esc(guide.question)}</h2><p>${esc(guide.answer)}</p>`:''}
    ${fields.length?`<h2>Information to prepare</h2><ul>${fields.map(f=>`<li>${esc(f)}</li>`).join('')}</ul>`:''}
    <h2>Before you pay</h2><p>${esc(item.payment_note || 'Review the service fee and scope at checkout.')} See the ${anchor('/refund-policy/','cancellation and refund summary')} or ${anchor('/contact/','contact support')} if the scope is unclear.</p>
    </article><div><div id="serviceGrid" role="status"></div><div class="booking-card" id="businessCard">${booking}</form></div></div></div></section>
    ${nav(related)}`;
  return page(item.path,item.title,guide?.intro || description,content,['checkout','service-business']);
}
function listing(items) {
  return links(items.map(s=>anchor(s.path,s.title)));
}
function guideIndex(items) {
  const title='Online legal services in India';
  const description='Compare live consultations, document services and help with registrations. Choose a service to check the fee and prepare your request.';
  return page('/services/',title,description,hero(title,description)+`<section class="section-sm"><div class="container guide-copy">
    <h2>Talk through a problem</h2><p>Choose a consultation to ask follow-up questions in real time. Choose chat for written answers, or book a voice or video session.</p>
    ${links(['instant-legal-advice','ai-lawyer'].map(serviceLink))}
    <h2>Prepare or review a document</h2><p>Start with document review if you already have a draft. For a new document, choose drafting and describe the terms you want it to cover.</p>
    ${links(['document-review','legal-drafting'].map(serviceLink))}
    ${listing(items.filter(s=>!s.featured_business))}
    <h2>Start or run a business</h2><p>Compare registration and filing assistance. Check which government fees are separate from the listed service fee.</p>
    ${links([serviceLink('business-services')])}${listing(items.filter(s=>s.featured_business))}
    </div></section>${nav([anchor('/lawyers/','Find an advocate'),anchor('/qa/','Free questions'),anchor('/app/','Get the app')])}`,['public-page']);
}

function publicProfile(person) {
  if(!person || !isListed(person)) fail(404);
  const name=person.display_name || 'Advocate';
  const skills=(person.expertise || []).map(x=>x.subcategory_name).filter(Boolean).join(', ');
  const location=[person.practice_city?.name,person.practice_state?.name].filter(Boolean).join(', ');
  const languages=(person.languages || []).map(code=>({en:'English',hi:'Hindi'})[code] || code).join(', ');
  const title=[name,location || skills].filter(Boolean).join(' — ');
  const facts=[
    ['Practice areas',skills],['Practice location',location],['Languages',languages],
    ['Experience', person.experience_years ? person.experience_years+' years' : ''],
    ['Enrolled since',person.enrollment_year],['Bar council',person.bar_council],
    ['High court',person.high_court],['Published reviews',person.reviews_count],
  ].filter(([,value])=>value).map(([k,v])=>`<p><strong>${k}</strong> ${esc(v)}</p>`).join('');
  return read('lawyers/profile.html')
    .replace(/<title>[\s\S]*?<meta name="description"[^>]+>/,()=>documentHead(profile(person.id),title,person.bio || title))
    .replace('Loading advocate profile…',()=>esc(name))
    .replace('<div class="panel" id="aboutPanel"></div>',()=>`<div class="panel" id="aboutPanel"><h2>About ${esc(name)}</h2><p>${esc(person.bio)}</p>${facts}</div>`)
    .replace('</main>',()=>nav([anchor('/lawyers/','Compare advocates'),serviceLink('instant-legal-advice')])+'</main>');
}
function discussion(p) {
  if(!p || !idOK(p.id)) fail(404);
  const answers=(p.answers || []).map(a=>{
    const author=esc(a.advocate || 'Advocate');
    return `<article class="card card-pad mt-2"><strong>Answered by ${author}</strong><p class="published-body">${esc(a.body)}</p></article>`;
  }).join('');
  return page(question(p),p.title,`Public legal question about ${p.category || 'legal advice'} on LawQik. ${p.title}`,
    hero(p.title,p.category || 'Public question',anchor('/qa/','Free legal questions'))+
    `<section class="section-sm"><div class="container guide-copy"><p class="muted">Asked by ${[p.public_name || 'Anonymous', p.public_state].filter(Boolean).map(esc).join(' · ')}</p>
    <p class="published-body">${esc(p.body)}</p>
    <h2>Advocate answers</h2><p>${p.answers?.length || 0} ${p.answers?.length === 1 ? 'reply' : 'replies'}</p>${answers || '<p>This question has no public answers yet.</p>'}
    <p class="mt-3">${anchor('/qa/?post='+p.id,'Open the community discussion')}</p></div></section>`+
    nav([...[p.newer,p.older].filter(q=>q && idOK(q.id)).map(q=>anchor(question(q),q.title)),
      anchor('/qa/','Browse questions'),serviceLink('instant-legal-advice')]),['public-page']);
}
function publishedPolicy(path,data) {
  if(!data?.title || !data?.body?.trim()) return null;
  return page(path,data.title,`Read LawQik’s published ${data.title} and find support for questions about your account or an order.`,
    hero(data.title,'LawQik')+`<section class="section-sm"><div class="container guide-copy published-body">${esc(data.body)}</div></section>`+
    nav([anchor('/contact/','Contact support'),anchor('/grievance/','Raise a complaint'),anchor('/services/','Legal services')]),['public-page']);
}

export async function publicResponse(url,api) {
  const path=url.pathname.replace(/\/index\.html$/,'/').replace(/([^/])$/,'$1/');
  const param=url.searchParams;
  if(path==='/robots.txt/') return {type:'text/plain',body:`User-agent: *\nAllow: /\nDisallow: /api/\nSitemap: ${origin}/sitemap.xml\n`};
  if(path==='/sitemap.xml/') return {type:'application/xml',body:await sitemap(api)};
  for (const [pagePath, apiSlug] of Object.entries(policies)) {
    if (path === '/' + apiSlug + '/' && path !== pagePath) {
      return {redirect:pagePath, status:308};
    }
  }
  if(Object.hasOwn(policies,path)) {
    const data=await get(api,'/policies/'+policies[path]);
    return {body:publishedPolicy(path,data) || read(path.slice(1)+'index.html')};
  }
  if(['/lawyers/profile.html/','/lawyers/profile/'].includes(path) && idOK(param.get('id'))) {
    return {redirect:profile(param.get('id'))};
  }
  const person=path.match(/^\/lawyers\/([1-9]\d*)\/$/);
  if(person) return {body:publicProfile(await get(api,'/lawyers/'+person[1]))};
  const code = path.match(/^\/bns-bnss-search\/(bnss?)\/(?:section-([1-9]\d{0,3}[a-z]?)\/)?$/);
  if (code) {
    const [,act,number] = code;
    if (url.pathname !== path) return {redirect:path,status:308};
    return {body:number
      ? sectionPage(act,number,await get(api,'/community/codes/'+act+'/'+number))
      : actDirectory(act,await sections(api))};
  }
  const post = path.match(/^\/qa\/([1-9]\d*)(?:\/[^/]+)?\/$/);
  if (post) {
    const data = await get(api, '/community/public-posts/' + post[1]);
    if (!data || String(data.id) !== post[1]) fail(404);
    const currentPath = question(data);
    if (path !== currentPath || url.pathname !== currentPath) {
      return {redirect:currentPath, status:308};
    }
    return {body:discussion(data)};
  }
  if(path==='/services/') return {body:guideIndex(await catalogue(api))};
  if(/^\/services\/(?:specialist\/[A-Za-z0-9_-]+|[a-z0-9-]+)\/$/.test(path) && !staticUrls.includes(path)){
    const items=await catalogue(api);
    const item=items.find(x=>x.path===path);
    if(!item) fail(404);
    return {body:servicePage(item,items)};
  }
  if(['/lawyers/','/qa/','/services/business-services/','/services/legal-drafting/'].includes(path)){
    // The interactive list remains usable even if a public preview feed times out.
    let body=read(path.slice(1)+'index.html');
    try {
      if (path === '/qa/' && idOK(param.get('post'))) {
        const selected = await get(api,'/community/public-posts/'+param.get('post'));
        if (selected && String(selected.id) === param.get('post')) {
          body = body.replace(canonical('/qa/'), () => canonical(question(selected)));
        }
      }
      if(path.startsWith('/services/')){
        const items=await catalogue(api);
        const current=items.find(x=>x.public_id===param.get('service'));
        if(param.get('service')) {
          if(current) return {redirect:current.path};
          fail(404);
        }
        const subset=items.filter(s=>!!s.featured_business===(path==='/services/business-services/'));
        if(subset.length) body=body.replace('</main>',()=>`<section class="container guide-copy section-sm"><h2>${path.includes('business')?'Registration and filing guides':'Specialist drafting requests'}</h2>${listing(subset)}</section></main>`);
      } else {
        const people=path==='/lawyers/';
        const rows=await records(api,people?'lawyers':'qa');
        const list=rows.slice(0,12).map(r=>people?anchor(profile(r.id),r.display_name):anchor(question(r),r.title));
        if(list.length) body=body.replace('</main>',()=>`<section class="container guide-copy section-sm"><h2>${people?'Advocate profiles':'Recent public questions'}</h2>${links(list)}</section></main>`);
      }
    } catch (error) {
      if (param.has('service')) throw error;
      // Static listings remain usable while the feed recovers.
    }
    return {body};
  }
  return null;
}

