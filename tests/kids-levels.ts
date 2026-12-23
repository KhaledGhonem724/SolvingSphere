// Run by KidsTest: plays the answer of every level with the real engine, and prints what is wrong.
import { readFileSync } from 'node:fs';
import { checkOrder, count, expand, type Level, python, read, runDraw, runMaze, sameDrawing, starsFor } from '../resources/js/kids/engine.ts';

const levels: Level[] = JSON.parse(readFileSync('database/data/kids_levels.json', 'utf8'));
const wrong: string[] = [];
const check = (name: string, ok: boolean) => ok || wrong.push(name);

for (const level of levels) {
    check(`${level.id}: texts`, [level.title, level.text, ...(level.steps ?? []).map((step) => step.text)].every((text) => !!text.en && !!text.ar));
    if (level.world === 'order') {
        const steps = level.steps!.map((step) => ({ type: 'step', value: step.id }));
        check(`${level.id}: right order`, checkOrder(level, steps).outcome === 'solved');
        check(`${level.id}: backwards`, checkOrder(level, [...steps].reverse()).outcome === 'order');
        check(`${level.id}: one missing`, checkOrder(level, steps.slice(0, -1)).outcome === 'missing');
        check(`${level.id}: other orders`, (level.also ?? []).every((order) => [...order].sort().join() === steps.map((step) => step.value).sort().join()));
        continue;
    }
    const program = expand(level.solution!);
    const used = JSON.stringify(program).match(/"type":"(\w+)"/g)!.map((part) => part.slice(8, -1));
    check(`${level.id}: blocks are offered`, used.every((type) => level.blocks!.includes(type)));
    check(`${level.id}: best is ${count(program)}`, count(program) === level.best);
    if (level.world === 'maze') {
        const { outcome } = runMaze(level, program);
        check(`${level.id}: ${outcome}`, outcome === 'solved');
        check(`${level.id}: rows of one length`, new Set(level.map!.map((row) => row.length)).size === 1);
    } else {
        const { lines, endless } = runDraw(program);
        check(`${level.id}: drawing`, !endless && sameDrawing(lines, lines) && !sameDrawing(lines.slice(0, Math.ceil(lines.length / 2)), lines));
    }
}

const [move, forever] = [{ type: 'move' }, { type: 'until', body: [{ type: 'left' }] }];
const road = { map: ['S.G'], dir: 'e' as const };
check('empty', runMaze(road, []).outcome === 'empty');
check('short', runMaze(road, [move]).outcome === 'short');
check('bump', runMaze(road, [{ type: 'left' }, move]).outcome === 'bump');
check('endless', runMaze(road, [forever]).outcome === 'endless');
check('endless and empty', runMaze(road, [{ type: 'until', body: [] }]).outcome === 'endless');
check('stops at the star', runMaze(road, [move, move, move]).outcome === 'solved');
check('a huge drawing ends', runDraw([{ type: 'repeat', value: 10, body: [{ type: 'repeat', value: 10, body: [{ type: 'repeat', value: 10, body: [{ type: 'forward', value: 50 }] }] }] }]).endless);
check('stars', [2, 3, 4, 5].map((n) => starsFor({ best: 2 }, Array(n).fill(move), 9)).join() === '3,2,2,1' && [1, 2, 3].map((n) => starsFor({}, [], n)).join() === '3,2,1');
// The same shape, drawn the other way around
check('other direction', sameDrawing(runDraw(expand([['repeat', 4, [['forward', 100], ['turnRight', 90]]]])).lines, runDraw(expand([['turnRight', 90], ['repeat', 4, [['forward', 100], ['turnLeft', 90]]]])).lines));
const saved = {
    blocks: { blocks: [{ type: 'kids_move' }, { type: 'kids_start', next: { block: { type: 'kids_repeat', id: 'a', fields: { VALUE: 3 }, inputs: { BODY: { block: { type: 'kids_step_soap' } } } } } }] },
};
check('reading blocks', python(read(saved)) === 'for i in range(3):\n    soap()');

console.log(wrong.length ? wrong.join('\n') : `ok ${levels.length}`);
