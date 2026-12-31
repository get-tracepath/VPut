// Uses only fixed public test itineraries, never customer data.
import {createRequire} from 'node:module';
const {chromium} = createRequire(import.meta.url)('playwright');
import fs from 'node:fs';
import {extract} from './toll-observations.mjs';

const baseline = JSON.parse(fs.readFileSync(new URL('../resources/roadai/toll-samples.json', import.meta.url)));
const browser = await chromium.launch({
    ...(process.env.CHROMIUM_PATH && {executablePath:process.env.CHROMIUM_PATH}),
    ...(process.env.HTTPS_PROXY && {proxy:{server:process.env.HTTPS_PROXY}})
});
const prices = {}, failed = [];
try {
    for (const [from,to] of baseline.routes) {
        const page = await browser.newPage({locale:'ru-RU', viewport:{width:1360,height:940}});
        try {
            await page.goto('https://www.russianhighways.ru/for_drivers/calculation/', {waitUntil:'domcontentloaded'});
            const widget = page.locator('.calculator');
            page.setDefaultTimeout(18000);
            await widget.locator("input").first().waitFor();
            await page.waitForTimeout(2000);
            for (const [i,name] of [from,to].entries()) {
                const input = i ? widget.locator("input").last() : widget.locator("input").first();
                if (i) await page.waitForTimeout(500);
                await input.click();
                if (!i) await page.waitForTimeout(600);
                if (name !== (i ? "Санкт-Петербург" : "Москва")) { await input.fill(name); await page.waitForTimeout(2000); }
                await widget.getByText(name,{exact:true}).first().click();
            }
            const calculate = widget.getByText('Рассчитать стоимость',{exact:false}).first();
            await calculate.waitFor();
            const [response] = await Promise.all([
                page.waitForResponse(r => {
                    const u = new URL(r.url());
                    return u.origin === 'https://calc.avtodor-tr.ru' && u.pathname.endsWith('/route.js') && r.ok();
                }),
                calculate.click()
            ]);
            // Read only the JSON payload in the public calculator response. Never evaluate script text.
            const raw = (await response.text()).trim();
            const start = raw.indexOf('data:{"tariffs":');
            if (start < 0 || !raw.endsWith('})')) throw new Error('schema');
            const rates = extract(JSON.parse(raw.slice(start+5,-2)));
            if (!Object.keys(rates).length) throw new Error('missing prices');
            for (const [key,value] of Object.entries(rates)) {
                if (Object.hasOwn(baseline.prices,key) && !prices[key]) prices[key] = value;
            }
        } catch {
            failed.push([from,to]);
        } finally {
            await page.close();
        }
    }
} finally {
    await browser.close();
}
process.stdout.write(JSON.stringify({prices,failed}));
