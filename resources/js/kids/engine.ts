/** What the kids' blocks mean. It reads the blocks as data, so no program text is ever run. */

export interface Text {
    en: string;
    ar: string;
}

export interface Level {
    id: string;
    world: 'maze' | 'draw' | 'order';
    title: Text;
    text: Text;
    /** Blocks the child can use */
    blocks?: string[];
    /** The number of blocks that gives three stars */
    best?: number;
    solution?: Move[];
    map?: string[];
    dir?: Dir;
    steps?: Array<{ id: string; icon: string; text: Text }>;
    /** Other right orders */
    also?: string[][];
}

/** ['repeat', 4, [['move']]] */
export type Move = [string, ...unknown[]];
export type Dir = 'n' | 'e' | 's' | 'w';

export interface Node {
    type: string;
    /** The block it came from, to light it up */
    id?: string;
    value?: string | number;
    body?: Node[];
    other?: Node[];
}

/** A block as Blockly saves it */
interface SavedBlock {
    type: string;
    id?: string;
    fields?: Record<string, string | number>;
    inputs?: Record<string, { block?: SavedBlock }>;
    next?: { block?: SavedBlock };
}

export const PREFIX = 'kids_';
const DIRS: Dir[] = ['n', 'e', 's', 'w'];
const STEP = { n: [0, -1], e: [1, 0], s: [0, 1], w: [-1, 0] } as const;
/** A program that never ends is stopped here */
const LIMIT = 500;

/** The program under the start block. Loose blocks are left out. */
export function read(saved: { blocks?: { blocks?: SavedBlock[] } }): Node[] {
    const start = saved.blocks?.blocks?.find((block) => block.type === `${PREFIX}start`);
    return chain(start?.next?.block);
}

function chain(block?: SavedBlock): Node[] {
    const nodes: Node[] = [];
    for (; block; block = block.next?.block) {
        const node: Node = { type: block.type.slice(PREFIX.length), id: block.id, value: block.fields?.VALUE };
        if (block.type.startsWith(`${PREFIX}step_`)) {
            node.value = node.type.slice('step_'.length);
            node.type = 'step';
        }
        if (['repeat', 'until', 'if', 'ifelse'].includes(node.type)) node.body = chain(block.inputs?.BODY?.block);
        if (node.type === 'ifelse') node.other = chain(block.inputs?.OTHER?.block);
        nodes.push(node);
    }
    return nodes;
}

/** The short form of the levels file */
export function expand(moves: Move[]): Node[] {
    return moves.map(([type, ...rest]) => {
        const lists = rest.filter(Array.isArray) as Move[][];
        const value = rest.find((part) => !Array.isArray(part)) as string | number | undefined;
        return { type, value, body: lists[0] && expand(lists[0]), other: lists[1] && expand(lists[1]) };
    });
}

export const count = (nodes: Node[]): number => nodes.reduce((sum, node) => sum + 1 + count(node.body ?? []) + count(node.other ?? []), 0);

export interface MazeFrame {
    id?: string;
    x: number;
    y: number;
    dir: Dir;
    bump?: boolean;
}

export type Outcome = 'solved' | 'empty' | 'bump' | 'short' | 'endless' | 'different' | 'order' | 'missing';

export const mazeStart = (map: string[], dir: Dir): MazeFrame => {
    const y = map.findIndex((row) => row.includes('S'));
    return { x: map[y].indexOf('S'), y, dir };
};

export function runMaze(level: Pick<Level, 'map' | 'dir'>, program: Node[]): { frames: MazeFrame[]; outcome: Outcome } {
    const map = level.map!;
    let now = mazeStart(map, level.dir!);
    const frames: MazeFrame[] = [now];
    let left = LIMIT;
    const turned = (dir: Dir, by: number) => DIRS[(DIRS.indexOf(dir) + by + 4) % 4];
    const open = (x: number, y: number) => (map[y]?.[x] ?? '#') !== '#';
    const there = () => map[now.y][now.x] === 'G';
    const path = (side: unknown) => {
        const [dx, dy] = STEP[turned(now.dir, side === 'left' ? -1 : side === 'right' ? 1 : 0)];
        return open(now.x + dx, now.y + dy);
    };

    /** Null while everything is fine */
    const run = (nodes: Node[]): Outcome | null => {
        for (const node of nodes) {
            if (there()) return 'solved';
            if (left-- <= 0) return 'endless';
            const { id } = node;
            let stop: Outcome | null = null;
            if (node.type === 'move') {
                const [dx, dy] = STEP[now.dir];
                if (!open(now.x + dx, now.y + dy)) {
                    frames.push({ ...now, id, bump: true });
                    return 'bump';
                }
                now = { ...now, id, x: now.x + dx, y: now.y + dy };
                frames.push(now);
            } else if (node.type === 'left' || node.type === 'right') {
                now = { ...now, id, dir: turned(now.dir, node.type === 'left' ? -1 : 1) };
                frames.push(now);
            } else if (node.type === 'repeat') {
                for (let i = 0; i < Number(node.value) && !stop; i++) stop = run(node.body ?? []);
            } else if (node.type === 'until') {
                while (!there() && !stop) stop = left-- <= 0 ? 'endless' : run(node.body ?? []);
            } else if (path(node.value)) {
                stop = run(node.body ?? []);
            } else {
                stop = run(node.other ?? []);
            }
            if (stop) return stop;
        }
        return there() ? 'solved' : null;
    };

    if (program.length === 0) return { frames, outcome: 'empty' };
    return { frames, outcome: run(program) ?? 'short' };
}

export interface Line {
    id?: string;
    x1: number;
    y1: number;
    x2: number;
    y2: number;
    color: string;
}

export interface PenFrame {
    id?: string;
    x: number;
    y: number;
    /** Degrees to the right of straight up */
    angle: number;
    /** How many lines are drawn by now */
    lines: number;
}

export function runDraw(program: Node[]): { frames: PenFrame[]; lines: Line[]; endless: boolean } {
    const lines: Line[] = [];
    let pen: PenFrame = { x: 0, y: 0, angle: 0, lines: 0 };
    let color = 'blue';
    const frames = [pen];
    let left = LIMIT;

    const run = (nodes: Node[]): boolean =>
        nodes.every((node) => {
            if (left-- <= 0) return false;
            const { id } = node;
            if (node.type === 'forward') {
                const turn = (pen.angle * Math.PI) / 180;
                const x = pen.x + Number(node.value) * Math.sin(turn);
                const y = pen.y - Number(node.value) * Math.cos(turn);
                lines.push({ id, x1: pen.x, y1: pen.y, x2: x, y2: y, color });
                pen = { ...pen, id, x, y, lines: lines.length };
                frames.push(pen);
            } else if (node.type === 'turnRight' || node.type === 'turnLeft') {
                pen = { ...pen, id, angle: pen.angle + (node.type === 'turnRight' ? 1 : -1) * Number(node.value) };
                frames.push(pen);
            } else if (node.type === 'color') {
                color = String(node.value);
            } else if (node.type === 'repeat') {
                for (let i = 0; i < Number(node.value); i++) if (!run(node.body ?? [])) return false;
            }
            return true;
        });

    return { endless: !run(program), frames, lines };
}

/** Whether two drawings look the same, whatever the order and the direction of their lines. */
export function sameDrawing(a: Line[], b: Line[]): boolean {
    const dots = (lines: Line[]) =>
        lines.flatMap(({ x1, y1, x2, y2 }) => {
            const parts = Math.max(1, Math.round(Math.hypot(x2 - x1, y2 - y1) / 5));
            return Array.from({ length: parts + 1 }, (_, i) => [x1 + ((x2 - x1) * i) / parts, y1 + ((y2 - y1) * i) / parts]);
        });
    const away = ([x, y]: number[], { x1, y1, x2, y2 }: Line) => {
        const [dx, dy] = [x2 - x1, y2 - y1];
        const along = Math.max(0, Math.min(1, ((x - x1) * dx + (y - y1) * dy) / (dx * dx + dy * dy)));
        return Math.hypot(x - x1 - along * dx, y - y1 - along * dy);
    };
    const inside = (these: Line[], those: Line[]) => dots(these).every((dot) => those.some((line) => away(dot, line) < 2));

    return a.length > 0 && b.length > 0 && inside(a, b) && inside(b, a);
}

export function checkOrder(level: Pick<Level, 'steps' | 'also'>, program: Node[]): { right: number; outcome: Outcome } {
    const given = program.map((node) => String(node.value));
    const orders = [level.steps!.map((step) => step.id), ...(level.also ?? [])];
    // How many steps from the start are right, in the order that fits best
    const right = Math.max(
        ...orders.map((order) => {
            const wrong = given.findIndex((id, i) => id !== order[i]);
            return wrong === -1 ? given.length : wrong;
        }),
    );

    if (given.length === 0) return { right, outcome: 'empty' };
    if (right < given.length) return { right, outcome: 'order' };
    return { right, outcome: given.length < orders[0].length ? 'missing' : 'solved' };
}

/** Fewer blocks give more stars. In the order games it is fewer tries. */
export function starsFor(level: Pick<Level, 'best'>, program: Node[], tries: number): number {
    const extra = level.best === undefined ? tries - 1 : count(program) - level.best;
    return extra <= 0 ? 3 : extra <= (level.best === undefined ? 1 : 2) ? 2 : 1;
}

/** The same program in Python, for the child to see. It is only shown. */
export function python(nodes: Node[], indent = ''): string {
    if (nodes.length === 0) return `${indent}pass`;
    const body = (part?: Node[]) => python(part ?? [], `${indent}    `);

    return nodes
        .map(({ type, value, body: inner, other }) => {
            switch (type) {
                case 'move':
                    return `${indent}move()`;
                case 'left':
                case 'right':
                    return `${indent}turn_${type}()`;
                case 'forward':
                    return `${indent}forward(${value})`;
                case 'turnRight':
                    return `${indent}right(${value})`;
                case 'turnLeft':
                    return `${indent}left(${value})`;
                case 'color':
                    return `${indent}color("${value}")`;
                case 'repeat':
                    return `${indent}for i in range(${value}):\n${body(inner)}`;
                case 'until':
                    return `${indent}while not at_star():\n${body(inner)}`;
                case 'if':
                    return `${indent}if path_${value}():\n${body(inner)}`;
                case 'ifelse':
                    return `${indent}if path_${value}():\n${body(inner)}\n${indent}else:\n${body(other)}`;
                default:
                    return `${indent}${value}()`;
            }
        })
        .join('\n');
}
