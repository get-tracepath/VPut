import assert from 'node:assert/strict';
import {chromium} from 'playwright';
const base='http://127.0.0.1:8000';
const browser=await chromium.launch();
try {
    const page=await browser.newPage({baseURL:base,serviceWorkers:'block'});
    page.setDefaultTimeout(9000);
    const errors=[];
    page.on('pageerror',err=>errors.push(err.message));
    page.on('response',response=>{
        if(response.status()>=500 && response.url().startsWith(base)) errors.push(response.url());
    });
    await page.route('**/*',route=>route.request().url().startsWith(base+'/') ? route.continue() : route.abort());
    await page.goto('/roadai/login');
    await page.fill('input[name=email]','browser@example.test');
    await page.fill('input[name=password]',process.env.BROWSER_PASSWORD);
    await page.click('form.entryForm button[type=submit]');
    await page.waitForURL('**/roadai/account');
    for (const width of [1440,390]) {
        await page.setViewportSize({width,height:900});
        for (const path of ['','/drivers','/saved','/ai','/people','/account']) {
            const response=await page.goto('/roadai'+path);
            assert.equal(response.status(),200,path);
            await page.locator('main').waitFor();
            if (!path) {
                await page.locator('#points .way').first().waitFor();
                await page.click('#add');
                assert.equal(await page.locator('#points .way').count(),3);
            }
            if (path==='/ai') {
                await page.click('details:has(#dayPlan) summary');
                await page.fill('#dayPlan [name=direction]','Тюмень — Екатеринбург');
                await page.fill('#dayPlan [name=budget]','12000');
                await page.click('#dayPlan button');
                assert.match(await page.inputValue('#ask input'),/12000/);
            }
            if (width===390) {
                assert.equal(await page.locator('.primaryNav a:visible').count(),5);
                const overflow=await page.evaluate(()=>document.documentElement.scrollWidth-innerWidth);
                assert.ok(overflow<=2,path+' overflow '+overflow);
            }
            console.log('Checked',width,path||'planner');
        }
    }
    await page.goto('/roadai/drivers');
    await page.click('button[formaction$="/subscriptions"]');
    await page.waitForURL('**/roadai/saved');
    await page.getByText('Отписаться').click();
    await page.getByText('Запись удалена.').waitFor();
    assert.deepEqual(errors,[]);
} finally { await browser.close(); }
