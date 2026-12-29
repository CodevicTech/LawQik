import { test } from 'node:test';
import assert from 'node:assert/strict';
import http from 'node:http';
import { publicResponse } from '../public-pages.js';

test('anonymous publishing follows edits, pagination, new records and withdrawals',async t=>{
  let state='initial';
  const api=http.createServer((req,res)=>{
    assert.equal(req.headers.authorization,undefined);
    assert.equal(req.headers.cookie,undefined);
    const route=new URL(req.url,'http://localhost');
    const active=state==='published' || state==='edited';
    const lawyer={id:33,display_name:'Example advocate',verification_status:'approved',is_active:true,bio:state};
    const post={id:42,title:'Rental question',body:state,answers:[{advocate:'Example advocate',body:'<script>alert(1)</script>'}]};
    const item={title:'New service',public_id:'SVC32',description:state,total_minor:12500,fields:[{label:'Topic'}]};
    let data;
    switch(route.pathname.slice('/api/v1'.length)){
      case '/policies/privacy-policy':
      case '/policies/terms-and-conditions':
      case '/policies/refund-and-cancellation-policy':
        if(active) data={title:'Policy',body:state+' <img> & $&'};
        break;
      case '/lawyers/search':
        data={data:active?[lawyer,{id:9,is_active:false,verification_status:'approved'}]:[]};
        break;
      case '/lawyers/33': if(active) data=lawyer; break;
      case '/community/code-index': data=active?['BNSS Section 173']:[]; break;
      case '/community/codes/bnss/173':
        if(active) data={title:'BNSS Section 173',body:'Example heading.\n\n'+state+' <script>alert(1)</script>'};
        break;
      case '/community/public-posts':
        data=active?(route.searchParams.get('page')==='1'?{data:[{id:40,title:'Another question'}],next_page_url:'next'}:{data:[post]}):{data:[]};
        break;
      case '/community/public-posts/42': if(active) data=post; break;
      case '/apps/client/contacts': data={custom_services:active?[item]:[]}; break;
    }
    res.writeHead(data?200:404,{'Content-Type':'application/json'});
    res.end(JSON.stringify({success:!!data,data}));
  });
  await new Promise(resolve=>api.listen(0,'127.0.0.1',resolve));
  t.after(()=>api.close());
  const get=path=>publicResponse(new URL(path,'https://lawqik.com'),'http://127.0.0.1:'+api.address().port);
  assert.deepEqual(await get('/privacy-policy/'), {redirect:'/privacy/',status:308});
  const dynamic=['/lawyers/33/','/qa/42/rental-question/','/services/specialist/SVC32/','/bns-bnss-search/bnss/section-173/'];
  const policies=['/privacy/','/terms/','/refund-policy/'];
  for(state of ['initial','published','edited','removed']){
    const active=state==='published'||state==='edited';
    const xml=(await get('/sitemap.xml')).body;
    assert.ok(!xml.includes('/lawyers/9/') && !xml.includes('/checkout/'));
    assert.equal(xml.includes('https://lawqik.com/bns-bnss-search/bnss/'),active);
    if(active) {
      assert.ok((await get('/bns-bnss-search/bnss/')).body.includes('href="'+dynamic[3]+'"'));
      assert.ok((await get('/qa/?post=42')).body.includes('rel="canonical" href="https://lawqik.com'+dynamic[1]+'"'));
      assert.equal((await get(dynamic[3].slice(0,-1))).redirect,dynamic[3]);
    }
    for(const path of dynamic){
      assert.equal(xml.includes('https://lawqik.com'+path),active);
      if(!active) { await assert.rejects(get(path),{status:404}); continue; }
      const {body}=await get(path);
      assert.ok(body.includes(state));
      assert.ok(body.includes('href="https://lawqik.com'+path+'"'));
      assert.ok(!body.includes('<script>alert'));
      assert.equal((body.match(/<h1\b/g)||[]).length,1);
    }
    for(const path of policies){
      const {body}=await get(path);
      if(active) assert.ok(body.includes(state+' &lt;img&gt; &amp; $&'));
      else assert.match(body, /This draft is not yet in effect/);
    }
    if(active) {
      for (const path of ['/qa/42/', '/qa/42/old-title/']) {
        assert.deepEqual(await get(path), {redirect:'/qa/42/rental-question/',status:308});
      }
      assert.equal((await get('/services/legal-drafting/?service=SVC32')).redirect, dynamic[2]);
      assert.ok((await get('/services/')).body.includes('New service'));
      assert.ok((await get('/lawyers/')).body.includes('/lawyers/33/'));
      assert.ok((await get('/qa/')).body.includes('/qa/40/another-question/'));
      assert.ok((await get(dynamic[2])).body.includes('data-service-id="SVC32"'));
    }
  }
});
