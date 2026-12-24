import { BALLOONS, letterColor, letterOf } from '@/components/community';
import { t } from '@/lib/i18n';

/** Where each balloon floats. The threads meet at KNOT. */
const PLACES = [
    [52, 172],
    [92, 100],
    [152, 52],
    [212, 30],
    [268, 30],
    [328, 52],
    [388, 100],
    [428, 172],
];
const KNOT = [240, 196];

/** Eight contest balloons on a band of the community's color, tied to a weight or to the lighthouse of Alexandria. */
export function CommunityArt({ art, color, className }: { art: 'balloons' | 'lighthouse'; color: string; className?: string }) {
    const lighthouse = art === 'lighthouse';

    return (
        <svg
            role="img"
            aria-label={lighthouse ? t('Contest balloons tied to the lighthouse of Alexandria') : t('Contest balloons')}
            viewBox={lighthouse ? '0 -4 480 420' : '0 -4 480 270'}
            fill="none"
            className={className}
        >
            <g stroke="#fff" strokeWidth="1.5" opacity=".75">
                {PLACES.map(([x, y]) => (
                    <path key={x} d={`M${x} ${y + 36}Q${(x + KNOT[0]) / 2} ${(y + KNOT[1]) / 2 + 36} ${KNOT[0]} ${KNOT[1]}`} />
                ))}
            </g>
            {PLACES.map(([x, y], index) => (
                <g key={x} fill={BALLOONS[index]} stroke="#fff" strokeWidth="2" strokeLinejoin="round">
                    <path d={`M${x - 5} ${y + 38}L${x} ${y + 29}L${x + 5} ${y + 38}Z`} strokeWidth="1.5" />
                    <ellipse cx={x} cy={y} rx="25" ry="30" />
                    <text x={x} y={y + 7} fill={letterColor(index)} stroke="none" fontSize="20" fontWeight="700" textAnchor="middle">
                        {letterOf(index)}
                    </text>
                </g>
            ))}
            {lighthouse ? (
                <>
                    <g fill={color} stroke="#fff" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round">
                        <path d="M184 372L193 296H287L296 372Z" />
                        <path d="M186 296H294" />
                        <path d="M208 296L213 250H267L272 296Z" />
                        <path d="M206 250H274" />
                        <path d="M224 250V220H256V250Z" />
                        <path d="M219 220H261" />
                        <path d="M225 220Q227 202 240 196Q253 202 255 220Z" />
                        <path d="M231 372V350Q240 340 249 350V372Z" />
                        <path d="M213 318V328M240 312V322M267 318V328M228 268V277M252 268V277M240 230V240" />
                        <path d="M160 372H320V386H160Z" />
                    </g>
                    <path
                        stroke="#fff"
                        strokeWidth="2.5"
                        strokeLinecap="round"
                        d="M92 400Q107 390 122 400T152 400T182 400T212 400T242 400T272 400T302 400T332 400T362 400T392 400"
                    />
                </>
            ) : (
                <path d="M240 196V214M216 252L224 214H256L264 252Z" fill={color} stroke="#fff" strokeWidth="2.5" strokeLinejoin="round" />
            )}
        </svg>
    );
}
