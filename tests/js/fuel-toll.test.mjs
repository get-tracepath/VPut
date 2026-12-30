import { test } from "node:test";
import assert from "node:assert/strict";
import { fuelGrade } from "../../public/roadai-assets/js/fuel-grade.js";
import { tollKnown, routeToll, tollStatus } from "../../public/roadai-assets/js/planner-toll.js";

test("explicit fuel grades normalize, ambiguous vehicle catalog fuel needs a choice", () => {
    for (const [label, expected] of [["АИ-92","92"],["Бензин АИ-95","95"],["АИ-98-К5","98"],["ДТ","diesel"],["Дизельное топливо зимнее","diesel"],["Бензин Regular",null],["Бензин Premium",null],["Газ",null],["92/95",null]]) assert.equal(fuelGrade(label), expected);
});
test("unknown tolls never become a free route", () => {
    assert.equal(routeToll({provider:"OSRM",segments:[]}), "");
    assert.equal(routeToll({provider:"2ГИС",segments:[],avoid:false}), "");
    assert.equal(routeToll({provider:"2ГИС",segments:[],avoid:true}), "0");
    assert.equal(routeToll({provider:"TomTom",segments:[{type:"toll"}]}), "");
    assert.equal(routeToll({provider:"TomTom",segments:[{type:"vignette"}]}), "");
    assert.equal(routeToll({provider:"TomTom",segments:[{type:"traffic"}]}), "0");
    assert.equal(routeToll({provider:"TomTom"}), "");
    assert.equal(tollKnown(""), false);
    assert.equal(tollKnown("0"), true);
    assert.equal(tollKnown("100.01"), true);
});

test("tariff status distinguishes unknown, free, paid and discounted sections", () => {
    assert.equal(tollStatus(routeToll({provider:"TomTom", segments:[]})), "Стоимость неизвестна");
    assert.equal(tollStatus(null), "Стоимость неизвестна");
    assert.equal(tollStatus("0"), "Бесплатная дорога");
    assert.equal(tollStatus(500), "Платная дорога (цена рассчитана)");
    assert.equal(tollStatus(0, true), "Платная дорога (цена рассчитана)");
});
