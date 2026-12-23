import { isRtl, t } from '@/lib/i18n';
import * as Blockly from 'blockly/core';
import * as Ar from 'blockly/msg/ar';
import * as En from 'blockly/msg/en';
import { useEffect, useRef } from 'react';
import { type Level, PREFIX } from './engine';

export type Saved = ReturnType<typeof Blockly.serialization.workspaces.save>;

export interface BlocksProps {
    level: Level;
    /** The last right answer, to start from */
    saved: Saved | null;
    /** The block that is running now */
    lit?: string;
    onChange: (saved: Saved) => void;
}

const choice = (options: Array<[string, string]>) => [{ type: 'field_dropdown', name: 'VALUE', options }];
const numbers = (values: number[]) => choice(values.map((n) => [String(n), String(n)]));
const inside = (name: string) => [{ type: 'input_statement', name }];
const joined = { previousStatement: null, nextStatement: null };

function define(level: Level) {
    const turns = numbers([30, 45, 60, 72, 90, 120, 144, 180]);
    const roads = choice([
        [t('ahead'), 'ahead'],
        [t('to the left'), 'left'],
        [t('to the right'), 'right'],
    ]);
    const blocks: Array<Record<string, unknown>> = [
        { type: 'start', message0: `🚩 ${t('start')}`, nextStatement: null, colour: 45 },
        { type: 'move', message0: `⬆️ ${t('move')}`, colour: 210, ...joined },
        { type: 'left', message0: `↺ ${t('turn left')}`, colour: 210, ...joined },
        { type: 'right', message0: `↻ ${t('turn right')}`, colour: 210, ...joined },
        { type: 'forward', message0: `✏️ ${t('draw a line %1')}`, args0: numbers([50, 100]), colour: 210, ...joined },
        { type: 'turnRight', message0: `↻ ${t('turn right %1')}`, args0: turns, colour: 260, ...joined },
        { type: 'turnLeft', message0: `↺ ${t('turn left %1')}`, args0: turns, colour: 260, ...joined },
        {
            type: 'color',
            message0: `🎨 ${t('color %1')}`,
            args0: choice([
                ['🔵', 'blue'],
                ['🔴', 'red'],
                ['🟢', 'green'],
                ['🟣', 'purple'],
                ['🟠', 'orange'],
            ]),
            colour: 330,
            ...joined,
        },
        {
            type: 'repeat',
            message0: `🔁 ${t('repeat %1 times')}`,
            args0: numbers([2, 3, 4, 5, 6, 7, 8, 9, 10]),
            message1: '%1',
            args1: inside('BODY'),
            colour: 120,
            ...joined,
        },
        { type: 'until', message0: `🔁 ${t('repeat until the star')} ⭐`, message1: '%1', args1: inside('BODY'), colour: 120, ...joined },
        { type: 'if', message0: `❓ ${t('if there is a road %1')}`, args0: roads, message1: '%1', args1: inside('BODY'), colour: 20, ...joined },
        {
            type: 'ifelse',
            message0: `❓ ${t('if there is a road %1')}`,
            args0: roads,
            message1: '%1',
            args1: inside('BODY'),
            message2: t('otherwise'),
            message3: '%1',
            args3: inside('OTHER'),
            colour: 20,
            ...joined,
        },
        ...(level.steps ?? []).map((step) => ({
            type: `step_${step.id}`,
            message0: `${step.icon} ${step.text[isRtl ? 'ar' : 'en']}`.replaceAll('%', '%%'),
            colour: 170,
            ...joined,
        })),
    ];
    // Defined again for every level: the steps are different, and Blockly warns when one is replaced
    for (const { type } of blocks) delete Blockly.Blocks[PREFIX + type];
    Blockly.common.defineBlocksWithJsonArray(blocks.map((block) => ({ ...block, type: PREFIX + block.type })));
}

/** The number a block has in the toolbox, when it is not the first one of its list */
const FIRST: Record<string, Record<string, string>> = { forward: { VALUE: '100' }, turnRight: { VALUE: '90' }, turnLeft: { VALUE: '90' } };

function begin(level: Level): Saved {
    const start = { type: `${PREFIX}start`, x: 24, y: 24, deletable: false, movable: false };
    // The same mix every time, and never the answer: every second step first, from the end
    const steps = [...(level.steps ?? [])].reverse();
    const mixed = [...steps.filter((_, i) => i % 2), ...steps.filter((_, i) => i % 2 === 0)];

    return {
        blocks: {
            languageVersion: 0,
            blocks: [start, ...mixed.map((step, i) => ({ type: `${PREFIX}step_${step.id}`, x: 60, y: 150 + i * 70, deletable: false }))],
        },
    };
}

export default function BlocksCore({ level, saved, lit, onChange }: BlocksProps) {
    const box = useRef<HTMLDivElement>(null);
    const workspace = useRef<Blockly.WorkspaceSvg | null>(null);
    const change = useRef(onChange);
    change.current = onChange;

    useEffect(() => {
        Blockly.setLocale((isRtl ? Ar : En) as unknown as Record<string, string>);
        // Brighter than Blockly's own, and dark enough for white text
        Blockly.utils.colour.setHsvSaturation(0.75);
        Blockly.utils.colour.setHsvValue(0.62);
        define(level);
        const dark = document.documentElement.classList.contains('dark');
        const narrow = box.current!.clientWidth < 520;
        // On touch screens they are as wide as a finger, but children move the blocks and not the bars
        Blockly.Scrollbar.scrollbarThickness = 8;
        // A block dropped near another one joins it: small fingers are not exact
        Blockly.config.snapRadius = 72;
        Blockly.config.connectingSnapRadius = 96;
        const ws = Blockly.inject(box.current!, {
            rtl: isRtl,
            renderer: 'zelos',
            // Otherwise they come from a server of Google's
            media: '/vendor/blockly/',
            sounds: false,
            trashcan: level.world !== 'order',
            toolbox: level.blocks && {
                kind: 'flyoutToolbox',
                contents: level.blocks.map((type) => ({ kind: 'block', type: PREFIX + type, fields: FIRST[type] })),
            },
            horizontalLayout: narrow,
            toolboxPosition: narrow ? 'end' : 'start',
            move: { scrollbars: true, drag: true, wheel: true },
            zoom: { startScale: narrow ? 0.9 : 0.95, controls: false, pinch: true, minScale: 0.5, maxScale: 1.3 },
            theme: new Blockly.Theme(
                `kids-${dark}`,
                {},
                {},
                dark
                    ? { workspaceBackgroundColour: '#0f172a', flyoutBackgroundColour: '#1e293b', flyoutOpacity: 1, scrollbarColour: '#64748b' }
                    : { workspaceBackgroundColour: '#ffffff', flyoutBackgroundColour: '#e0f2fe', flyoutOpacity: 1, scrollbarColour: '#94a3b8' },
            ),
        });
        workspace.current = ws;

        try {
            Blockly.serialization.workspaces.load(saved ?? begin(level), ws);
        } catch {
            // The level has changed since then
            Blockly.serialization.workspaces.load(begin(level), ws);
        }
        ws.clearUndo();
        change.current(Blockly.serialization.workspaces.save(ws));
        ws.addChangeListener((event) => {
            if (!event.isUiEvent && !ws.isDragging()) change.current(Blockly.serialization.workspaces.save(ws));
        });

        const resize = new ResizeObserver(() => Blockly.svgResize(ws));
        resize.observe(box.current!);
        return () => {
            resize.disconnect();
            ws.dispose();
        };
        // The page makes a new one for every level
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    useEffect(() => workspace.current?.highlightBlock(lit ?? null), [lit]);

    return <div ref={box} className="absolute inset-0" />;
}
