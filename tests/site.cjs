const assert=require('assert'),fs=require('fs'),cp=require('child_process'),crypto=require('crypto'),{chromium}=require(process.env.PLAYWRIGHT||'playwright');
const U='http://127.0.0.1:8090/',pics=process.env.PICS,SHOT=process.env.SHOT,sql=s=>cp.execFileSync('mariadb',['-N','u380752258_catalogue','-e',s]).toString().trim();
(async()=>{const b=await chromium.launch({executablePath:process.env.CHROME,args:['--no-sandbox','--no-proxy-server']});try{
 const ctx=async()=>{const c=await b.newContext({viewport:{width:1366,height:768},acceptDownloads:true}),p=await c.newPage();p.on('pageerror',e=>{throw e;});p.on('dialog',d=>d.accept());return p;},shot=(p,n)=>SHOT?p.screenshot({path:`${SHOT}/${n}.png`}):0,flash=p=>p.innerText('.flash');
 const A=await ctx();
 // an upload key from the first setup page (config.php) goes on working until a new one is made
 const R=process.env.ROOT_DIR,sha=x=>crypto.createHash('sha256').update(x).digest('hex');let key='a'.repeat(48);
 const send=async f=>{const d=fs.readFileSync(pics+'/'+f);const r=await fetch(U+'picture-upload/index.php?action=upload&name='+f+'&sha256='+crypto.createHash('sha256').update(d).digest('hex'),{method:'POST',headers:{'X-Upload-Key':key,'Content-Type':'application/octet-stream'},body:d});return(await r.text()).trim();};
 // nobody gets in without a login
 for(const x of['index.php','index.php?page=users','pdf.php?id=1']){const r=await fetch(U+x,{redirect:'manual'});assert.equal(r.status,303,x);}assert.equal((await fetch(U+'image.php?id=1')).status,403);
 // first Admin: needs the database password
 await A.goto(U);assert(A.url().endsWith('install.php'));await A.fill('[name=dbp]','wrong');await A.fill('[name=new1]','Test-pass-1');await A.fill('[name=new2]','Test-pass-1');await A.click('button');assert((await flash(A)).includes('database password is not correct'));assert.equal(sql('select count(*) from catalogue_users'),'0');
 await A.fill('[name=dbp]','local-test');await A.fill('[name=new1]','Test-pass-1');await A.fill('[name=new2]','Test-pass-1');await shot(A,'1-install');await A.click('button');assert((await flash(A)).includes('ready'));assert(!sql('select pass_hash from catalogue_users').includes('Test-pass'));
 // Settings: the key is shown once; the old one stops
 await A.click('text=Settings');assert((await A.innerText('main')).includes('No key yet'));fs.writeFileSync(R+'/picture-upload-data/config.php','<?php return '+`['db_password'=>'x','key_hash'=>'${sha(key)}'];`);await A.waitForTimeout(2500);await A.reload();assert((await A.innerText('main')).includes('Key is active'));
 const files=fs.readdirSync(pics).sort();assert.equal(await send(files[0]),'OK\nresult=saved');
 await A.click('main button');const old=key;key=await A.inputValue('#key');assert(/^[0-9a-f]{48}$/.test(key));await shot(A,'11-settings');for(const f of files.slice(1))assert.equal(await send(f),'OK\nresult=saved');const now=key;key=old;assert.equal(await send(files[1]),'WRONG KEY');key=now;
 await A.goto(U+'picture-upload/setup.php');assert(A.url().includes('page=settings'));assert.equal(await A.locator('#key').count(),0);assert((await A.innerText('main')).includes('Last picture received'));await A.goto(U);
 // no category yet, then Category Master
 assert((await A.innerText('main')).includes('Add a category first'));await A.click('text=Category Master >> nth=0');
 for(const c of['Crystal','Modern & Ring','Empty']){await A.click('text=Add Category >> nth=0');await A.fill('#edit [name=name]',c);await A.click('#edit button[value=save]');}
 await A.click('text=Add Category >> nth=0');await A.fill('#edit [name=name]','crystal');await A.click('#edit button[value=save]');assert((await flash(A)).includes('there already'));
 await A.click('text=Add Category >> nth=0');await A.fill('#edit [name=name]','झूमर');await A.click('#edit button[value=save]');assert((await flash(A)).includes('English letters'));
 await A.click('tr:has-text("Empty") button.danger');assert((await flash(A)).includes('deleted'));await shot(A,'2-category-master');
 // Pending: checks, then one name for many
 await A.click('nav >> text=Pending');assert.equal(await A.locator('#grid .card').count(),60);assert((await A.innerText('h1')).includes('70'));
 await A.click('button[value=save]');assert.equal(await A.innerText('#problem'),'Select at least one picture.');
 const box=i=>A.locator('#grid .card input[type=checkbox]').nth(i),nm=i=>A.locator('#grid .card input[name^=name]').nth(i);
 for(const i of[0,1,2,3,4])await box(i).check();await A.click('button[value=save]');assert.equal(await A.innerText('#problem'),'Select a category.');
 await A.selectOption('[name=category]',{label:'Crystal'});await A.click('button[value=save]');assert((await A.innerText('#problem')).includes('Enter a name'));
 await A.fill('#onename','Crystal Drop');await A.click('#fill');await A.waitForFunction(()=>document.querySelectorAll('input[name^="name["]')[4].value==='Crystal Drop 5');await A.fill('[name=notes]','Brass, 24 inch');await shot(A,'3-pending');await A.click('button[value=save]');assert.equal(await flash(A),'5 pictures saved in Crystal.');
 assert.equal(sql("select group_concat(name order by name),min(notes),max(notes) from chandelier_pictures where category_id is not null"),'Crystal Drop 1,Crystal Drop 2,Crystal Drop 3,Crystal Drop 4,Crystal Drop 5\tBrass, 24 inch\tBrass, 24 inch');
 // the numbers go on; typing a name selects its picture; all 60 at once
 await A.click('#all');await A.fill('#onename','Crystal Drop');await A.click('#fill');await A.waitForFunction(()=>document.querySelectorAll('input[name^="name["]')[0].value==='Crystal Drop 6');await A.selectOption('[name=category]',{label:'Modern & Ring'});await A.click('button[value=save]');assert.equal(await flash(A),'60 pictures saved in Modern & Ring.');assert.equal(await A.locator('#grid .card').count(),5);
 await nm(0).fill('Ring <b>One</b>');assert(await box(0).isChecked());await A.selectOption('[name=category]',{label:'Crystal'});await A.click('button[value=save]');assert.equal(await flash(A),'1 picture saved in Crystal.');
 // delete: gone from the page, not sent again
 await box(0).check();await A.click('button.danger');assert.equal(await flash(A),'1 picture deleted.');assert.equal(await A.locator('#grid .card').count(),3);const gone=sql('select file_name from chandelier_pictures where deleted_at is not null');assert.equal(await send(gone),'OK\nresult=already there');assert.equal((await A.request.get(U+'image.php?id='+sql('select id from chandelier_pictures where deleted_at is not null'))).status(),404);
 // Category Wise: open, edit, move, back to Pending
 await A.click('text=Category Wise');await A.waitForTimeout(600);await shot(A,'4-category-wise');await A.click('.tile:has-text("Crystal")');assert.equal(await A.locator('.card').count(),6);await A.waitForTimeout(500);await shot(A,'5-category');
 await A.click('.card:has-text("Ring <b>One") >> text=Edit');assert.equal(await A.inputValue('#edit [name=name]'),'Ring <b>One</b>');await A.fill('#edit [name=name]','Ring One');await A.fill('#edit [name=notes]','Line 1\nLine 2');await shot(A,'6-edit');await A.click('#edit button[value=edit]');assert.equal(await flash(A),'Ring One saved.');assert.equal(sql("select replace(notes,'\\n','|') from chandelier_pictures where name='Ring One'"),'Line 1|Line 2');
 await A.locator('.card:has-text("Ring One") input[type=checkbox]').check();await A.selectOption('.bar [name=category]',{label:'Modern & Ring'});await A.click('button[value=move]');assert.equal(await flash(A),'1 picture moved to Modern & Ring.');
 await A.locator('.card input[type=checkbox]').first().check();await A.click('button[value=pending]');assert.equal(await flash(A),'1 picture moved to Pending.');assert.equal(await A.locator('.card').count(),4);
 // Company Master and the PDFs
 await A.click('text=Company Master');await A.fill('[name=name]','Test Lights');await A.fill('[name=mobile]','90000 00000');await A.setInputFiles('[name=logo]',{name:'x.webp',mimeType:'image/webp',buffer:Buffer.from('no picture')});await A.click('main button');assert((await flash(A)).includes('was not saved'));assert.equal(await A.inputValue('[name=name]'),'Test Lights');cp.execFileSync('python3',['-c',"from PIL import Image;import sys;Image.open(sys.argv[1]).save('/tmp/logo-test.webp')",pics+'/'+files[3]]);await A.setInputFiles('[name=logo]','/tmp/logo-test.webp');await A.click('main button');assert.equal(await flash(A),'Company saved.');assert((await A.locator('.logo').evaluate(i=>i.naturalWidth))>0);await shot(A,'7-company');
 await A.click('text=Category Master');for(const[c,pages]of[['Crystal',1],['Modern & Ring',16]]){const[d]=await Promise.all([A.waitForEvent('download'),A.click(`tr:has-text("${c}") >> text=Download PDF`)]);const f=(process.env.OUT||'/tmp')+'/'+d.suggestedFilename();await d.saveAs(f);const t=cp.execFileSync('pdfinfo',[f]).toString();assert(new RegExp('Pages:\\s+'+pages+'\\b').test(t),t);assert.equal(cp.execFileSync('pdfimages',['-list',f]).toString().split('\n').filter(l=>/ image /.test(l)).length>=(pages-1)*4,true);}
 await A.click('tr:has-text("Crystal") button.danger');assert((await flash(A)).includes('has 4 pictures'));
 // User Master, and what a User can do
 await A.click('text=User Master');await A.click('text=Add User');await A.fill('#edit [name=name]','Ravi');await A.fill('#edit [name=username]','ravi');await A.fill('#edit [name=new]','short');await A.click('#edit form button >> nth=0');assert.equal(await A.locator('dialog[open]').count(),1);await A.fill('#edit [name=new]','Ravi-pass-1');await A.click('#edit form button >> nth=0');assert.equal(await flash(A),'Ravi saved.');await shot(A,'8-users');
 await A.click('tr:has-text("bizskill") >> text=Edit');await A.selectOption('#edit [name=role]','User');await A.click('#edit form button >> nth=0');assert((await flash(A)).includes('your own Admin'));
 const V=await ctx();await V.goto(U);for(const[p,ok]of[['bad-pass-1',0],['Ravi-pass-1',1]]){await V.fill('[name=username]','Ravi');await V.fill('[name=pw]',p);if(!ok)await shot(V,'9-login');await V.click('button');if(!ok)assert((await flash(V)).includes('not correct'));}
 assert.deepEqual(await V.locator('nav a').allInnerTexts(),['Pending 4','Category Wise']);assert.equal(await V.locator('.danger').count(),0);assert.equal((await V.request.get(U+'index.php?page=users')).status(),403);
 const tok=await V.locator('[name=token]').first().inputValue(),id=sql('select id from chandelier_pictures where deleted_at is null and category_id is null limit 1');assert.equal((await V.request.post(U+'index.php?page=pending',{form:{token:tok,'ids[]':id,do:'delete'}})).status(),403);assert.equal((await V.request.post(U+'index.php?page=pending',{form:{token:'x','ids[]':id,do:'delete'}})).status(),400);assert.equal(sql('select count(*) from chandelier_pictures where deleted_at is not null'),'1');
 // made Inactive: out at once
 await A.click('tr:has-text("Ravi") >> text=Edit');await A.selectOption('#edit [name=active]','0');await A.click('#edit form button >> nth=0');await V.goto(U);assert(V.url().includes('page=login'));
 // many wrong tries: blocked, also with the right password
 for(let i=0;i<10;i++){await V.fill('[name=username]','bizskill');await V.fill('[name=pw]','nope-nope');await V.click('button');}await V.fill('[name=pw]','Test-pass-1');await V.click('button');assert((await flash(V)).includes('Too many'));
 // phone
 await A.setViewportSize({width:390,height:800});for(const x of['pending','categories','category-master','users','company','settings']){await A.goto(U+'index.php?page='+x);assert(await A.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),x);}await A.goto(U);await A.waitForTimeout(400);await shot(A,'10-phone');
 await A.click('text=Log out');assert(A.url().includes('page=login'));await A.goto(U+'index.php?page=users');assert(A.url().includes('page=login'));
 console.log('Catalogue site: all checks passed');
}finally{await b.close();}})().catch(e=>{console.error(e);process.exit(1);});
