import assert from 'node:assert/strict';
import {
  lunarExportDateLabel,
  lunarExportFramePlan,
  lunarExportTimelinePosition,
} from '../assets/js/lunar-libration-export-timeline.js';

const plan = lunarExportFramePlan(5, 3, 30);
assert.equal(plan.duration, 15);
assert.equal(plan.frameCount, 450);
assert.equal(plan.timestampForFrame(449), 449 / 30);

const beforeFirstBoundary = lunarExportTimelinePosition(1 / 3 - 1e-6, 3, 0.02);
const firstBoundary = lunarExportTimelinePosition(1 / 3, 3, 0.02);
const secondBoundary = lunarExportTimelinePosition(2 / 3, 3, 0.02);
assert.equal(beforeFirstBoundary.cycleIndex, 0);
assert.ok(beforeFirstBoundary.cycleProgress < 1);
assert.deepEqual(firstBoundary, { cycleIndex: 1, cycleProgress: 0, closingBlend: 0 });
assert.deepEqual(secondBoundary, { cycleIndex: 2, cycleProgress: 0, closingBlend: 0 });

const beforeClosingBlend = lunarExportTimelinePosition(0.99, 3, 0.02);
const duringClosingBlend = lunarExportTimelinePosition(0.999, 3, 0.02);
const end = lunarExportTimelinePosition(1, 3, 0.02);
assert.equal(beforeClosingBlend.closingBlend, 0);
assert.ok(duringClosingBlend.closingBlend > 0 && duringClosingBlend.closingBlend < 1);
assert.equal(end.closingBlend, 1);

const single = lunarExportFramePlan(5, 1, 30);
assert.equal(single.duration, 5);
assert.equal(single.frameCount, 150);

assert.equal(lunarExportDateLabel(Date.parse('2026-10-01T01:30:00Z'), 'America/Argentina/Buenos_Aires'), '30/09/2026');
assert.equal(lunarExportDateLabel(Date.parse('2026-10-11T12:00:00Z'), 'UTC'), '11/10/2026');
assert.equal(lunarExportDateLabel(Number.NaN, 'UTC'), '--/--/----');

console.log('lunar libration export timeline: OK');
