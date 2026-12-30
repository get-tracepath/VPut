import test from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { departureResolver } from "../../public/roadai-assets/js/departure-zone.js";

const load = name => JSON.parse(readFileSync(new URL("../../resources/roadai/" + name + ".json", import.meta.url)));
const groups = load("city-zones"), cities = load("cities");

test("departure takes priority over profile and device", () => {
    const resolve = departureResolver(groups, cities, " г. Тюмень ");
    assert.equal(resolve({name: "Москва"}, "UTC").zone, "Europe/Moscow");
    assert.equal(resolve({name: "Адрес", lat: 55.75, lon: 37.61}, "UTC").zone, "Europe/Moscow");
    assert.equal(resolve({name: ""}, "UTC").zone, "Asia/Yekaterinburg");
    assert.equal(departureResolver(groups, cities, "")({}, "Asia/Omsk").zone, "Asia/Omsk");
    assert.deepEqual(Object.values(groups).flat().sort(), Object.keys(cities).sort());
});

test("ambiguous coordinates leave the profile zone in place", () => {
    const resolve = departureResolver({A:["a"], B:["b"]}, {a:[50,60], b:[50.01,60]}, "b");
    assert.equal(resolve({lat:50, lon:60}, "UTC").zone, "B");
});
