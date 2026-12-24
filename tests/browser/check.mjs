import assert from 'node:assert/strict';
import {chromium} from 'playwright';
const base='http://127.0.0.1:8000';
async function onboard(tab) {
    await tab.waitForURL('**/roadai/consent');
    await tab.check('input[name=consent]');
    await tab.click('form.entryForm button[type=submit]');
    await tab.waitForURL('**/roadai/account');
    await tab.click('#geoSkip');
}
const browser=await chromium.launch();
try {
    const page=await browser.newPage({baseURL:base,serviceWorkers:'block'});
    page.setDefaultTimeout(9000);
    const errors=[], simulated=[];
    page.on('pageerror',err=>errors.push(err.message));
    page.on('response',response=>{
        if(response.headers()['x-vput-test']==='partial-retry') {
            simulated.push([response.status(),response.url()]);
            return;
        }
        if(response.status()>=500 && response.url().startsWith(base)) errors.push(response.url());
    });
    await page.route('**/*',route=>route.request().url().startsWith(base+'/') ? route.continue() : route.abort());
    await page.goto('/roadai/login');
    await page.fill('input[name=email]','browser@example.test');
    await page.fill('input[name=password]',process.env.BROWSER_PASSWORD);
    await page.click('form.entryForm button[type=submit]');
    await onboard(page);
    for (const width of [1440,390]) {
        await page.setViewportSize({width,height:900});
        for (const path of ['','/drivers','/saved','/ai','/people','/account']) {
            const response=await page.goto('/roadai'+path);
            assert.equal(response.status(),200,path);
            await page.locator('main').waitFor();
            if (!path || path==='/ai') {
                const controls=path ? ['#ask','#ask button','#clearChat','#quickPrompts button'] :
                    ['#build','#add','#swapRoute','.stepNav button','input[name=departure]'];
                for (const selector of controls) {
                    const radius=await page.locator(selector).first().evaluate(el=>getComputedStyle(el).borderTopLeftRadius);
                    assert.equal(radius,'12px',selector);
                }
                const surface=path ? '.aiConversation .bubble' : '.plannerPanel';
                assert.equal(await page.locator(surface).first().evaluate(el=>getComputedStyle(el).borderTopLeftRadius),'22px',surface);
            }
            if (!path) {
                await page.locator('#points .way').first().waitFor();
                const box=async selector=>page.locator(selector).first().boundingBox();
                const map=await box('#map'), panel=await box('.plannerPanel');
                console.log('Bounds planner',width,JSON.stringify([map,panel,await box('#budget'),await box('.hero'),await box('#poiCategory')]));
                assert.ok(map.width>=width-2 && map.height>165);
                if (width===390) {
                    await page.click('#sheetToggle');
                    assert.ok((await box('#map')).height>map.height+100);
                    await page.click('#sheetToggle');
                } else assert.equal(Math.round(panel.width),390);
                await page.evaluate(()=>{
                    document.querySelector('#borderAlert').hidden=false;
                    document.querySelector('#gisSearch').hidden=false;
                });
                const warning=await box('#borderAlert'), search=await box('#gisQuery'), filter=await box('#poiCategory');
                assert.ok(search.x+search.width<=warning.x && filter.x+filter.width<=warning.x);
                await page.click('#budgetOpen');
                await page.locator('#budgetDetails[open]').waitFor();
                await page.click('#budgetClose');
                await page.click('#add');
                assert.equal(await page.locator('#points .way').count(),3);
            }
            if (path==='/ai') {
                assert.equal(await page.locator('#dayPlan').count(),0);
                await page.mouse.move(1,1);
                await page.locator('#promptMotion').waitFor();
                const rail=page.locator('#quickPrompts');
                assert.equal(await rail.locator('.promptSet:last-child button').count(),16);
                await page.waitForFunction(()=>document.querySelector('#quickPrompts').scrollLeft>100);
                const start=await rail.evaluate(el=>el.scrollLeft);
                await page.waitForFunction(x=>document.querySelector('#quickPrompts').scrollLeft<x-3,start);
                await page.click('#promptMotion');
                const stopped=await rail.evaluate(el=>el.scrollLeft);
                await page.waitForTimeout(140);
                assert.equal(await rail.evaluate(el=>el.scrollLeft),stopped);
                await rail.locator('.promptSet:last-child button').first().click();
                assert.equal(await page.inputValue('#ask input'),'Тюмень → Екатеринбург');
                console.log('Bounds chat',width,JSON.stringify(await Promise.all(['#messages','#ask','.aiSettings'].map(sel=>page.locator(sel).boundingBox()))));
                assert.equal(await page.locator('.primaryNav a').first().innerText().then(s=>s.trim()),width===390?'Карта':'Планировщик');
            }
            if (width===390) {
                assert.equal(await page.locator('.primaryNav a:visible').count(),5);
                const overflow=await page.evaluate(()=>document.documentElement.scrollWidth-innerWidth);
                assert.ok(overflow<=2,path+' overflow '+overflow);
            }
            console.log('Checked',width,path||'planner');
        }
    }
    await page.context().grantPermissions(['geolocation'],{origin:base});
    await page.context().setGeolocation({latitude:57.1412, longitude:65.456});
    await page.goto('/roadai/ai');
    await page.click('.aiSettings summary');
    await page.click('#geoSettings');
    await page.click('#geoAllow');
    await page.getByText('Старт · ваше местоположение',{exact:true}).waitFor();
    await page.click('#geoSettings');
    await page.click('#geoSkip');
    await page.goto('/roadai/drivers');
    await page.click('button[formaction$="/subscriptions"]');
    await page.waitForURL('**/roadai/saved');
    await page.getByText('Отписаться').click();
    await page.getByText('Запись удалена.').waitFor();
    let pathRequests=0;
    page.on('request',req=>{ if (req.url()===base+'/roadai/path') pathRequests++; });
    await page.route('**/roadai/path',route=>route.fulfill({json:{
        key:'00000000-0000-4000-8000-000000000001',minutes:240,meters:325000,
        line:[[57.153,65.534],[56.85,62.71],[56.838,60.605]],
        segments:[],alternatives:[],borders:[],provider:'2ГИС',toll_rub:125.75
    }}));
    const requested=[];
    await page.route('**/roadai/places',route=>{
        const {section}=route.request().postDataJSON();
        requested.push(section);
        if(section===3 && requested.filter(i=>i===3).length===1) return route.fulfill({status:503,headers:{'x-vput-test':'partial-retry'},json:{message:'test'}});
        return route.fulfill({json:{items:[],offline:false}});
    });
    await page.goto('/roadai');
    await page.fill('input[data-route-index="0"]','Тюмень');
    await page.fill('input[data-route-index="1"]','Екатеринбург');
    await page.click('#build');
    await page.locator('#alongRoute summary').waitFor();
    await page.click('#build');
    await page.locator('#alongRoute summary').click();
    assert.equal(pathRequests,1);
    console.log('Checked repeat route without a second network request');
    await page.locator('#townOptions button').filter({hasText:'Камышлов'}).first().waitFor();
    await page.locator('#filters summary').click();
    await page.locator('input[name=poiFilter][value="АЗС"]').check();
    await page.locator('#filters summary').click();
    await page.locator('#retryPlaces').click();
    await page.waitForFunction(()=>document.querySelector('#scan').textContent.includes('1 из 1'));
    assert.deepEqual(simulated,[[503,base+'/roadai/places']]);
    assert.deepEqual(requested.sort(),[0,3,3,6]);
    assert.equal(await page.inputValue('[name=toll]'),'125.75');
    await page.route('**/fuel-prices?*',route=>route.fulfill({json:{
        region:'Тюмень',prices:{95:65.52,98:72.45},date:'2026-12-24',url:'https://wherefuel.ru/'
    }}));
    await page.evaluate(()=>{
        const fuel=document.querySelector('#budget [name=fuel]');
        fuel.value='Бензин Regular';
        fuel.dispatchEvent(new Event('input',{bubbles:true}));
    });
    await page.waitForFunction(()=>document.querySelector('#budget [name=price]').value==='65.52');
    assert.equal(await page.inputValue('[data-region]'),'tyumen');
    await page.evaluate(()=>{
        const grade=document.querySelector('[data-grade]');
        grade.value='98';
        grade.dispatchEvent(new Event('change',{bubbles:true}));
    });
    await page.waitForFunction(()=>document.querySelector('#budget [name=price]').value==='72.45');
    await page.route('**/roadai/map-catalog',route=>{
        const building=route.request().postDataJSON().action==='inspect';
        const item=building ? {type:'building',id:'123',name:'Дом',address:'Ленина, 1'} :
            {type:'branch',id:'234',name:'Кафе',location_hint:'2 этаж',rating:4.7,hours:['Пн · 10:00–20:00']};
        return route.fulfill({json:{items:[{...item,lat:57.15,lon:65.53}]}});
    });
    await page.evaluate(async()=>{
        const {inspectPlace}=await import('/roadai-assets/js/map-catalog.js?v=ui6');
        document.querySelector('#stopCard').showModal();
        await inspectPlace({lat:57.15,lon:65.53},{id:'123'});
    });
    await page.click('#stopCard .placeCompany');
    assert.match(await page.innerText('#mapObject'),/2 этаж/);
    assert.match(await page.innerText('#mapObject'),/10:00/);
    assert.equal(await page.locator('#stopCard .placeTabs').count(),0);
    await page.click('#stopClose');
    console.log('Checked fuel prices, toll and building directory');
    console.log('Checked city projection and partial retry with stubbed map responses');
    const driver=await browser.newPage({baseURL:base,serviceWorkers:'block'});
    driver.on('pageerror',err=>errors.push(err.message));
    driver.setDefaultTimeout(9000);
    await driver.route('**/*',route=>route.request().url().startsWith(base+'/') ? route.continue() : route.abort());
    await driver.goto('/roadai/login');
    await driver.fill('input[name=email]','driver@example.test');
    await driver.fill('input[name=password]',process.env.BROWSER_PASSWORD);
    await driver.click('form.entryForm button[type=submit]');
    await onboard(driver);
    // Keep departure in the future but on the same local calendar day.
    const now=new Date();
    const zone=now.getUTCHours()<12?'UTC':'America/Adak';
    const date=now.toISOString().slice(0,10);
    const response=await driver.request.post(base+'/roadai/trips',{
        headers:{'X-CSRF-TOKEN':await driver.locator('meta[name=csrf-token]').getAttribute('content'),Accept:'application/json'},
        data:{
            points:[{name:'Тюмень',lat:57.153,lon:65.534},{name:'Екатеринбург',lat:56.838,lon:60.605}],
            departure:date,departure_timezone:zone,leave_time:'18:00',vehicle:'Тестовый автомобиль',
            fuel:'АИ-95',km:325,minutes:255,price:60.2,crew:1,days:1,factor:1,consumption:9.8,
            nights:0,rooms:1,night:0,food:0,toll:0,extra:0,publish_seats:3,
            pets:'Можно с животными',smoke:'Не курить',luggage:'Средний багаж',talk:'По настроению',
            music:'С музыкой',ac:'Есть кондиционер',seat:'Нет детского кресла',company:'Без предпочтений'
        }
    });
    assert.equal(response.status(),201);
    const {url}=await response.json();
    await page.goto('/roadai/ai');
    await page.fill('#ask input','Найди поездку из Тюмени в Екатеринбург, нас двое, до 700 рублей');
    await page.click('#ask button');
    await page.locator('.aiRide').first().waitFor();
    assert.match(await page.locator('.aiRide').first().innerText(),/Тестовый автомобиль/);
    await page.locator('.aiRide').first().click();
    await page.locator('[name=seats_count]').waitFor();
    assert.equal(await page.inputValue('[name=seats_count]'),'2');
    console.log('Checked chat search and two-seat handoff to booking');
    assert.match(await page.locator('[data-seat-quote]').innerText(),/639,12/);
    assert.match((await page.locator('[data-booking] output').innerText()).replace(/\s/g,''),/1278,24₽/);
    await page.click('[data-booking] button');
    await page.locator('form[action$="/withdraw"]').waitFor();
    await driver.goto(url);
    await driver.click('button[value=accepted]');
    await driver.locator('form[action$="/decide"]').waitFor({state:'detached'});
    await driver.click('form[action$="/start"] button');
    await driver.click('form[action$="/complete"] button');
    await driver.locator('form[action$="/complete"]').waitFor({state:'detached'});
    await page.goto(url);
    await page.click('button[value=confirmed]');
    await page.locator('.starOptions label').last().click();
    await page.fill('#reviews-trip textarea','Спасибо за поездку!');
    await page.click('.tripReview button');
    await page.getByText('Отзыв сохранён').waitFor();
    await driver.goto('/roadai/account');
    await driver.getByText('Спасибо за поездку!').first().waitFor({state:'attached'});
    await page.goto('/roadai/saved');
    await page.locator('[data-travel-map] circle').last().click();
    assert.match(await page.locator('[data-travel-map] output').innerText(),/Екатеринбург/);
    console.log('Checked two-seat booking, approval, start, arrival, passenger confirmation and review');
    assert.deepEqual(errors,[]);
} finally { await browser.close(); }
