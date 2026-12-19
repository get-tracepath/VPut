import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';

const source = await readFile(new URL('../../public/roadai-assets/js/planner-budget.js', import.meta.url), 'utf8');
const { calculateBudget } = await import('data:text/javascript;base64,' + Buffer.from(source).toString('base64'));

test('budget is calculated in kopecks, including extra expenses', () => {
    const values = { km: 100, consumption: 8, factor: 1, price: 60, rooms: 1, nights: 0, night: 0, days: 1, crew: 3, food: 0, toll: 0, extra: 0.01 };
    assert.deepEqual(calculateBudget(key => values[key]), { litres: 8, fuel: 48000, hotel: 0, meals: 0, toll: 0, total: 48001 });
});
