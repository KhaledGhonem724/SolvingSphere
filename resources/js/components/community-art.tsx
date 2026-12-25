import { BALLOONS, letterColor, letterOf } from '@/components/community';
import { LANDMARKS } from '@/components/community-landmarks';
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

/** Eight contest balloons on a band of the community's color, tied to a weight or to a landmark of its governorate. */
export function CommunityArt({ art, color, className }: { art: string; color: string; className?: string }) {
    const place = LANDMARKS[art];

    return (
        <svg
            role="img"
            aria-label={place ? t('Contest balloons above: {name}', { name: t(place.landmark) }) : t('Contest balloons')}
            viewBox={place ? '0 -4 480 420' : '0 -4 480 270'}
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
            {place ? (
                <g fill={color} stroke="#fff" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round">
                    {place.scene}
                </g>
            ) : (
                <path d="M240 196V214M216 252L224 214H256L264 252Z" fill={color} stroke="#fff" strokeWidth="2.5" strokeLinejoin="round" />
            )}
        </svg>
    );
}
