import { type ReactNode } from 'react';

/** The parts that several drawings share. Every drawing starts under the knot of the balloons (240, 196) and stands on y = 386. */
const Water = () => <path d="M92 400Q107 390 122 400T152 400T182 400T212 400T242 400T272 400T302 400T332 400T362 400T392 400" fill="none" />;
const Ground = () => <path d="M92 386H388" />;
const Palm = ({ x, y, size }: { x: number; y: number; size: number }) => (
    <g transform={`translate(${x} ${y}) scale(${size})`} strokeWidth={2.5 / size}>
        <path d="M-8 0Q4 -70 -5 -152H6Q14 -70 8 0Z" />
        <path d="M-7 -30L9 -34M-4 -62L10 -66M-3 -94L10 -98M-4 -124L8 -128" fill="none" />
        <path d="M0 -152Q-34 -150 -54 -112Q-28 -138 0 -152ZM0 -152Q34 -150 54 -112Q28 -138 0 -152Z" />
        <path d="M0 -152Q-32 -182 -66 -154Q-32 -164 0 -152ZM0 -152Q32 -182 66 -154Q32 -164 0 -152Z" />
        <path d="M0 -152Q-14 -184 -42 -188Q-22 -172 0 -152ZM0 -152Q14 -184 42 -188Q22 -172 0 -152Z" />
        <path d="M0 -152Q-9 -174 0 -190Q9 -174 0 -152Z" />
    </g>
);
const each = (places: number[], draw: (place: number) => ReactNode) => places.map((place) => <g key={place}>{draw(place)}</g>);

/** One landmark for each governorate of Egypt. The keys are also in Group::ART. */
export const LANDMARKS: Record<string, { governorate: string; landmark: string; scene: ReactNode }> = {
    lighthouse: {
        governorate: 'Alexandria',
        landmark: 'Lighthouse of Alexandria',
        scene: (
            <>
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
                <Water />
            </>
        ),
    },
    cairo: {
        governorate: 'Cairo',
        landmark: 'Cairo Tower',
        scene: (
            <>
                <path d="M118 386V338H148V386ZM148 386V356H188V386ZM292 386V350H326V386ZM326 386V330H358V386Z" />
                <path d="M128 350H138M128 364H138M160 368H176M302 364H316M337 344H347M337 358H347M337 372H347" />
                <path d="M222 372L230 238H250L258 372Z" />
                <path d="M229 252L252 274M251 252L228 274L254 302M252 274L226 302L256 334M254 302L224 334L257 368M256 334L223 368" fill="none" />
                <path d="M226 238L218 214H262L254 238Z" />
                <path d="M232 238L229 214M240 238V214M248 238L251 214" />
                <path d="M228 214L232 204H248L252 214ZM240 204V196" />
                <path d="M204 372H276V386H204Z" />
                <Ground />
            </>
        ),
    },
    giza: {
        governorate: 'Giza',
        landmark: 'The pyramids of Giza',
        scene: (
            <>
                <path d="M146 286L206 386H86ZM334 286L394 386H274Z" />
                <path d="M146 286L160 386M334 286L348 386" />
                <path d="M240 196L340 386H140Z" />
                <path d="M240 196L270 386" />
                <path d="M219 236L228 230L237 238L247 230L254 238L261 236" fill="none" />
                <path d="M200 296H226M188 320H214M222 336H252M172 350H206M212 364H246M280 316H298M286 344H312M284 366H322" />
                <Ground />
            </>
        ),
    },
    qalyubia: {
        governorate: 'Qalyubia',
        landmark: 'The Delta Barrages',
        scene: (
            <>
                {each([92, 130, 168, 274, 312, 350], (x) => (
                    <path d={`M${x} 386V318H${x + 38}V386H${x + 32}V352Q${x + 19} 334 ${x + 6} 352V386Z`} />
                ))}
                <path d="M88 304H392V318H88Z" />
                <path d="M240 216V196" />
                <path d="M210 386V232H270V386Z" />
                <path d="M203 232V212H213V221H223V212H233V221H247V212H257V221H267V212H277V232Z" />
                <path d="M224 386V340Q240 318 256 340V386Z" />
                <path d="M226 256V274M240 252V274M254 256V274M210 288H270" />
                <Water />
            </>
        ),
    },
    sharqia: {
        governorate: 'Sharqia',
        landmark: 'The cat of Tell Basta',
        scene: (
            <>
                <path d="M278 366Q316 366 306 322Q302 312 296 322Q302 350 276 350" />
                <path d="M222 262Q196 306 200 372H280Q284 306 258 262Q240 274 222 262Z" />
                <path d="M226 372V322M254 372V322M240 372V334" />
                <path d="M212 284Q240 306 268 284M208 296Q240 320 272 296" fill="none" />
                <path d="M240 196V222" />
                <path d="M217 200L227 223Q240 217 253 223L263 200L266 242Q262 268 240 272Q218 268 214 242Z" />
                <path d="M225 242Q231 235 236 242ZM244 242Q249 235 255 242ZM236 253H244L240 258Z" />
                <path d="M222 256L208 254M222 260L210 264M258 256L272 254M258 260L270 264" />
                <path d="M180 372H300V386H180Z" />
                <Ground />
            </>
        ),
    },
    dakahlia: {
        governorate: 'Dakahlia',
        landmark: 'The house of Ibn Luqman in Mansoura',
        scene: (
            <>
                <path d="M140 386V284L148 272L156 284L164 272L172 284L180 272L188 284L196 272L204 284L212 272L220 284L228 272L236 284L244 272L252 284L260 272L268 284L276 272L284 284L292 272L300 284L308 272L316 284L324 272L332 284L340 272V386Z" />
                <path d="M224 290V234H256V290Z" />
                <path d="M217 226H263V234H217ZM229 226V212H251V226Z" />
                <path d="M229 212Q230 201 240 196Q250 201 251 212Z" />
                <path d="M235 268V252Q240 246 245 252V268" />
                <path d="M158 304H198V340H158ZM282 304H322V340H282Z" />
                <path d="M158 316H198M158 328H198M171 304V340M185 304V340M282 316H322M282 328H322M295 304V340M309 304V340" />
                <path d="M216 386V332Q240 302 264 332V386Z" />
                <path d="M224 386V336Q240 316 256 336V386M240 326V386" />
                <Ground />
            </>
        ),
    },
    gharbia: {
        governorate: 'Gharbia',
        landmark: 'The mosque of al-Sayyid al-Badawi in Tanta',
        scene: (
            <>
                {each([130, 350], (x) => (
                    <>
                        <path d={`M${x - 12} 386V272H${x + 12}V386ZM${x - 9} 264V238H${x + 9}V264Z`} />
                        <path d={`M${x - 18} 264H${x + 18}V272H${x - 18}ZM${x - 14} 232H${x + 14}V238H${x - 14}Z`} />
                        <path d={`M${x - 8} 232L${x} 210L${x + 8} 232ZM${x} 290V302M${x} 324V336`} />
                    </>
                ))}
                <path d="M196 302Q194 256 240 230Q286 256 284 302Z" />
                <path d="M212 302Q212 264 240 230Q268 264 268 302M240 230V302" fill="none" />
                <path d="M240 230V214M246 198A9 9 0 1 0 246 212A7 7 0 1 1 246 198Z" />
                <path d="M190 302H290V318H190Z" />
                <path d="M154 318H326V386H154Z" />
                <path d="M224 386V348Q240 328 256 348V386ZM172 386V356Q183 342 194 356V386M286 386V356Q297 342 308 356V386" />
                <Ground />
            </>
        ),
    },
    monufia: {
        governorate: 'Monufia',
        landmark: 'The pigeon towers of Denshway',
        scene: (
            <>
                <path d="M126 386L138 284Q156 254 174 284L186 386ZM294 386L306 284Q324 254 342 284L354 386Z" />
                <path d="M206 386L218 232Q240 178 262 232L274 386Z" />
                {each([252, 284, 316, 348], (y) => (
                    <path d={`M223 ${y + 8}L228 ${y}L233 ${y + 8}ZM235 ${y + 8}L240 ${y}L245 ${y + 8}ZM247 ${y + 8}L252 ${y}L257 ${y + 8}Z`} />
                ))}
                {each([156, 324], (x) => (
                    <path
                        d={`M${x - 9} 306L${x - 5} 298L${x - 1} 306ZM${x + 1} 306L${x + 5} 298L${x + 9} 306ZM${x - 11} 338L${x - 7} 330L${x - 3} 338ZM${x + 3} 338L${x + 7} 330L${x + 11} 338Z`}
                    />
                ))}
                <path d="M232 386V370Q240 360 248 370V386M150 386V372Q156 364 162 372V386M318 386V372Q324 364 330 372V386" />
                <path
                    d="M288 246Q298 234 306 246Q314 234 324 246M150 236Q158 226 165 236Q172 226 180 236M346 214Q353 205 360 214Q367 205 374 214"
                    fill="none"
                />
                <Ground />
            </>
        ),
    },
    beheira: {
        governorate: 'Beheira',
        landmark: 'The Rosetta Stone',
        scene: (
            <>
                <path d="M174 372V252L200 216L240 196L270 212L304 268V338L282 372Z" />
                <path d="M204 230H270M194 243H280M186 256H288M184 269H294" strokeDasharray="1 7 9 6 4 7" strokeWidth="4" />
                <path d="M174 282Q220 288 304 282M174 328Q230 322 304 328" fill="none" />
                <path d="M184 294H294M184 305H290M184 316H294" strokeDasharray="14 5 5 5" />
                <path d="M184 339H290M184 349H284M184 359H278" strokeDasharray="3 5" />
                <path d="M156 372H324V386H156Z" />
                <Ground />
            </>
        ),
    },
    'kafr-el-sheikh': {
        governorate: 'Kafr El Sheikh',
        landmark: 'The boats of Lake Burullus',
        scene: (
            <>
                {each([118, 362], (x) => (
                    <>
                        <path d={`M${x} 366V306L${x + 24} 358H${x}`} />
                        <path d={`M${x - 26} 366H${x + 28}L${x + 18} 384H${x - 16}Z`} />
                    </>
                ))}
                <path d="M240 352V196" />
                <path d="M247 208Q300 268 308 338H247ZM233 230Q196 280 186 338H233Z" />
                <path d="M247 262Q270 266 290 264M247 300Q276 304 302 300M233 284Q218 288 206 286" fill="none" />
                <path d="M158 350H322Q312 384 280 386H200Q168 384 158 350Z" />
                <path d="M164 362H316" />
                <Water />
            </>
        ),
    },
    damietta: {
        governorate: 'Damietta',
        landmark: 'The furniture of Damietta',
        scene: (
            <>
                <path d="M210 318L194 240Q192 216 216 218Q226 200 240 196Q254 200 264 218Q288 216 286 240L270 318Z" />
                <path d="M218 306L206 246Q206 230 222 232Q232 216 240 214Q248 216 258 232Q274 230 274 246L262 306Z" />
                <path d="M209 262L240 232L271 262M214 288L240 262L266 288M209 262L240 292L271 262M224 306L240 292L256 306" fill="none" />
                <path d="M200 268Q160 260 162 284Q166 298 180 298V320M280 268Q320 260 318 284Q314 298 300 298V320" fill="none" />
                <path d="M184 316Q240 296 296 316L302 336H178Z" />
                <path d="M182 336Q170 358 184 386H196Q190 360 206 336ZM298 336Q310 358 296 386H284Q290 360 274 336Z" />
                <path d="M206 336Q240 354 274 336" />
                <Ground />
            </>
        ),
    },
    'port-said': {
        governorate: 'Port Said',
        landmark: 'The Suez Canal building in Port Said',
        scene: (
            <>
                {each([138, 342], (x) => (
                    <>
                        <path d={`M${x - 26} 300Q${x - 28} 272 ${x} 256Q${x + 28} 272 ${x + 26} 300ZM${x} 256V242`} />
                        <path d={`M${x - 32} 300H${x + 32}V314H${x - 32}Z`} />
                    </>
                ))}
                <path d="M100 314H380V386H100Z" />
                <path d="M204 266Q202 230 240 208Q278 230 276 266ZM240 208V196" />
                <path d="M222 266Q222 234 240 208Q258 234 258 266" fill="none" />
                <path d="M196 266H284V284H196ZM188 284H292V386H188Z" />
                <path d="M216 266V284M232 266V284M248 266V284M264 266V284" />
                {each([112, 137, 162, 300, 325, 350], (x) => (
                    <path d={`M${x} 386V342Q${x + 9} 326 ${x + 18} 342V386Z`} />
                ))}
                {each([198, 229, 260], (x) => (
                    <path d={`M${x} 386V326Q${x + 11} 304 ${x + 22} 326V386Z`} />
                ))}
                <Water />
            </>
        ),
    },
    ismailia: {
        governorate: 'Ismailia',
        landmark: 'El Ferdan Bridge',
        scene: (
            <>
                <path d="M146 320H174V386H146ZM306 320H334V386H306Z" />
                <path d="M240 196V300" />
                <path d="M92 298L160 232L240 300L320 232L388 298V320H92Z" />
                <path d="M126 265V320M160 232V320M200 266V320M240 300V320M280 266V320M320 232V320M354 265V320" />
                <path d="M126 265L160 320L200 266L240 320L280 266L320 320L354 265M92 320L126 265M388 320L354 265" fill="none" />
                <path d="M84 320H396V332H84Z" />
                <Water />
            </>
        ),
    },
    suez: {
        governorate: 'Suez',
        landmark: 'The ships of the Suez Canal',
        scene: (
            <>
                <path d="M240 266V196M240 206L262 218L240 228" />
                {each([152, 184, 216, 248, 280], (x) => (
                    <path
                        d={`M${x} 314H${x + 32}V338H${x}Z${x < 280 ? `M${x} 290H${x + 32}V314H${x}Z` : ''}${x > 152 && x < 280 ? `M${x} 266H${x + 32}V290H${x}Z` : ''}`}
                    />
                ))}
                <path d="M160 320V332M168 320V332M176 320V332M224 296V308M232 296V308M240 296V308M192 272V284M200 272V284M208 272V284M288 320V332M296 320V332M304 320V332" />
                <path d="M320 338V262H356V338ZM314 252H362V262H314ZM330 252V236H344V252Z" />
                <path d="M328 276H348M328 292H348M328 308H348" />
                <path d="M98 326L104 338H384L366 388H134Q108 376 98 326Z" />
                <path d="M112 356H376" />
                <Water />
            </>
        ),
    },
    'north-sinai': {
        governorate: 'North Sinai',
        landmark: 'The palms of Arish',
        scene: (
            <>
                <Palm x={148} y={386} size={0.62} />
                <Palm x={332} y={386} size={0.68} />
                <Palm x={240} y={386} size={1} />
                <path d="M190 386Q200 372 216 378Q226 366 240 376Q256 366 266 378Q282 372 290 386Z" />
                <Ground />
                <Water />
            </>
        ),
    },
    'south-sinai': {
        governorate: 'South Sinai',
        landmark: "Saint Catherine's Monastery",
        scene: (
            <>
                <path d="M84 386L154 262L186 296L240 196L292 282L330 246L396 386Z" />
                <path d="M240 196L228 240L244 262L232 292M330 246L322 280L336 304M154 262L148 292L160 316" fill="none" />
                <path d="M196 342V310L220 296L244 310V342Z" />
                <path d="M256 342V288H286V342ZM252 288L271 272L290 288ZM271 272V256M264 262H278" />
                <path d="M265 312V302Q271 295 277 302V312ZM214 322H226" />
                <path d="M130 386V338H142V346H154V338H166V346H178V338H190V346H202V338H214V346H226V338H238V346H250V338H262V346H274V338H286V346H298V338H310V346H322V338H334V346H346V338H354V386Z" />
                <path d="M230 386V368Q240 356 250 368V386M156 362V372M184 362V372M210 362V372M272 362V372M300 362V372M328 362V372" />
                <Ground />
            </>
        ),
    },
    'red-sea': {
        governorate: 'Red Sea',
        landmark: 'The reefs of the Red Sea',
        scene: (
            <>
                <path d="M222 226L231 206H249L258 226ZM240 206V196M227 216H253" />
                <path d="M92 230Q107 220 122 230T152 230T182 230T212 230T242 230T272 230T302 230T332 230T362 230T392 230" fill="none" />
                <path d="M272 292L312 266Q302 292 312 318Z" />
                <path d="M172 292Q196 252 236 254Q264 262 280 292Q264 322 236 330Q196 332 172 292Z" />
                <path d="M212 260Q200 292 212 326M238 254Q226 292 238 330M260 268Q252 292 260 316" fill="none" />
                <path d="M190 284H190.1" strokeWidth="7" />
                <path d="M118 278L98 266V290ZM116 278Q132 262 152 278Q132 294 116 278Z" />
                <path d="M162 262H162.1M156 248H156.1" strokeWidth="6" />
                <path
                    d="M134 386V338M134 370Q112 366 112 342M134 358Q158 356 156 328M112 354Q100 352 100 340M156 344Q168 342 168 330"
                    fill="none"
                    strokeWidth="7"
                />
                <path d="M208 386Q210 356 226 356Q236 344 250 356Q268 354 270 386Z" />
                <path d="M226 372Q234 364 240 372T254 372" fill="none" />
                <path d="M304 386Q298 340 340 340Q384 342 378 386Z" />
                <path d="M318 374Q316 356 332 360Q344 366 340 350M352 378Q344 366 356 360Q368 360 364 376" fill="none" />
                <Ground />
            </>
        ),
    },
    matrouh: {
        governorate: 'Matrouh',
        landmark: 'The fortress of Shali in Siwa',
        scene: (
            <>
                <path d="M126 386V346L140 340V312L160 304V276L184 268V242L206 236V214L240 196L268 212V240L292 248V278L314 284V312L336 318V346L354 352V386Z" />
                <path
                    d="M184 268L212 276V306L188 312V344M240 196L236 236L262 244V286L244 292V330M292 278L272 286M314 312L286 320V350L262 356M160 304L172 322M206 236L222 244"
                    fill="none"
                />
                <path
                    d="M222 222H222.1M250 224H250.1M200 254H200.1M228 262H228.1M280 262H280.1M174 290H174.1M202 292H202.1M282 300H282.1M250 310H250.1M302 298H302.1M154 326H154.1M214 326H214.1M304 334H304.1M324 334H324.1M172 344H172.1M140 358H140.1M212 354H212.1M340 364H340.1M290 368H290.1"
                    strokeWidth="6"
                />
                <path d="M228 386V368Q238 356 248 368V386Z" />
                <Palm x={112} y={386} size={0.42} />
                <Palm x={370} y={386} size={0.46} />
                <Ground />
            </>
        ),
    },
    fayoum: {
        governorate: 'Fayoum',
        landmark: 'The waterwheels of Fayoum',
        scene: (
            <>
                {each([0, 30, 60, 90, 120, 150, 180, 210, 240, 270, 300, 330], (turn) => (
                    <path d="M231 209V198H249V209Z" transform={`rotate(${turn} 240 292)`} />
                ))}
                <circle cx="240" cy="292" r="84" />
                <circle cx="240" cy="292" r="66" />
                {each([0, 30, 60, 90, 120, 150], (turn) => (
                    <path d="M240 208V376" transform={`rotate(${turn} 240 292)`} />
                ))}
                <circle cx="240" cy="292" r="34" />
                <path d="M182 386L233 292H247L298 386H284L240 306L196 386Z" />
                <circle cx="240" cy="292" r="10" />
                <path d="M92 352H138V386M342 386V352H388M92 386H388" fill="none" />
                <Water />
            </>
        ),
    },
    'beni-suef': {
        governorate: 'Beni Suef',
        landmark: 'The pyramid of Meidum',
        scene: (
            <>
                <path d="M94 386Q150 338 200 332H280Q330 338 386 386Z" />
                <path d="M196 344L208 268H272L284 344Q240 332 196 344Z" />
                <path d="M212 268L220 228H260L268 268ZM224 228L230 196H250L256 228Z" />
                <path d="M204 296H276M200 320H280M217 246H263M228 212H252" />
                <path d="M226 268V296M252 268V296M238 296V320M262 296V320M214 296V320M240 228V246M232 246V268M250 246V268" />
                <path d="M138 370H152M176 356H188M220 366H236M286 358H302M324 372H338" />
                <Ground />
            </>
        ),
    },
    minya: {
        governorate: 'Minya',
        landmark: 'Nefertiti of Tell el-Amarna',
        scene: (
            <>
                <path d="M224 322L220 358H260L256 322Z" />
                <path d="M172 386Q176 356 218 348Q240 364 262 348Q304 356 308 386Z" />
                <path
                    d="M190 386Q196 368 218 362Q240 378 262 362Q284 368 290 386M208 386Q214 378 224 376Q240 388 256 376Q266 378 272 386"
                    fill="none"
                />
                <path d="M204 270Q198 272 200 286Q202 296 208 296M276 270Q282 272 280 286Q278 296 272 296" />
                <path d="M205 262Q202 310 226 330Q240 340 254 330Q278 310 275 262Z" />
                <path d="M200 266L176 208Q240 184 304 208L280 266Q240 250 200 266Z" />
                <path d="M186 232Q240 212 294 232M190 242Q240 222 290 242" fill="none" />
                <path d="M236 256V240Q232 230 240 226Q248 230 244 240V256" />
                <path d="M214 286Q222 278 232 286Q222 291 214 286ZM248 286Q258 278 266 286Q258 291 248 286Z" />
                <path d="M212 276Q222 270 233 276M247 276Q258 270 268 276M240 284L236 304H244M231 316Q240 310 249 316Q240 323 231 316Z" fill="none" />
                <Ground />
            </>
        ),
    },
    assiut: {
        governorate: 'Assiut',
        landmark: 'The Monastery of al-Muharraq',
        scene: (
            <>
                {each([164, 316], (x) => (
                    <>
                        <path d={`M${x} 236V216M${x - 7} 223H${x + 7}`} />
                        <path d={`M${x - 20} 262Q${x - 20} 242 ${x} 234Q${x + 20} 242 ${x + 20} 262Z`} />
                        <path d={`M${x - 24} 262H${x + 24}V270H${x - 24}ZM${x - 20} 270H${x + 20}V386H${x - 20}Z`} />
                        <path d={`M${x - 8} 306V290Q${x} 280 ${x + 8} 290V306ZM${x - 20} 318H${x + 20}M${x} 336V350`} />
                    </>
                ))}
                <path d="M240 262V196M225 218H255" strokeWidth="4" />
                <path d="M184 386V302L240 258L296 302V386Z" />
                <path d="M184 312H296" />
                <circle cx="240" cy="290" r="11" />
                <path d="M240 279V301M229 290H251" />
                <path d="M220 386V346Q240 320 260 346V386ZM240 334V386" />
                <path d="M96 386V346H144V386ZM336 386V346H384V386Z" />
                <path d="M112 360V370M128 360V370M352 360V370M368 360V370" />
                <Ground />
            </>
        ),
    },
    sohag: {
        governorate: 'Sohag',
        landmark: 'The temple of Abydos',
        scene: (
            <>
                <path d="M230 258L234 222H246L250 258Z" />
                <path d="M224 214H256V222H224ZM224 206H256V214H224ZM226 198H254V206H226ZM240 198V196" />
                <path d="M104 258H376L368 274H112ZM112 274H368V292H112Z" />
                <path d="M126 283H200M280 283H354" strokeDasharray="3 6 8 5" />
                <circle cx="240" cy="283" r="5" />
                <path d="M233 283Q222 276 210 280M247 283Q258 276 270 280" fill="none" />
                {each([116, 146, 176, 206, 258, 288, 318, 348], (x) => (
                    <path d={`M${x} 292H${x + 16}V362H${x}ZM${x + 5} 306H${x + 11}M${x + 5} 318H${x + 11}M${x + 5} 330H${x + 11}`} />
                ))}
                <path d="M100 362H380V386H100Z" />
                <path d="M214 386L224 362H256L266 386ZM220 372H260" />
                <Ground />
            </>
        ),
    },
    qena: {
        governorate: 'Qena',
        landmark: 'The temple of Dendera',
        scene: (
            <>
                <path d="M226 212Q192 194 156 208Q168 226 228 224ZM254 212Q288 194 324 208Q312 226 252 224Z" />
                <path d="M176 209Q200 212 226 218M304 209Q280 212 254 218" fill="none" />
                <circle cx="240" cy="212" r="16" />
                <path d="M104 234H376L364 254H116Z" />
                <path d="M118 254H362L370 386H110Z" />
                <path d="M116 268H364" />
                {each([140, 172, 204, 276, 308, 340], (x) => (
                    <>
                        <path d={`M${x - 8} 306H${x + 8}V386H${x - 8}Z`} />
                        <path d={`M${x - 11} 268H${x + 11}V280H${x - 11}ZM${x - 8} 280H${x + 8}Q${x + 9} 298 ${x} 304Q${x - 9} 298 ${x - 8} 280Z`} />
                        <path
                            d={`M${x - 8} 282Q${x - 15} 296 ${x - 10} 306M${x + 8} 282Q${x + 15} 296 ${x + 10} 306M${x - 4} 290H${x - 3}M${x + 3} 290H${x + 4}`}
                        />
                    </>
                ))}
                <path d="M222 386V296H258V386ZM218 286H262V296H218Z" />
                <Ground />
            </>
        ),
    },
    luxor: {
        governorate: 'Luxor',
        landmark: 'The temple of Luxor',
        scene: (
            <>
                <path d="M132 262V222L150 228L132 234M348 262V222L330 228L348 234M176 262V232L194 238L176 244M304 262V232L286 238L304 244" />
                <path d="M100 386L116 274H212L218 386ZM380 386L364 274H268L262 386Z" />
                <path d="M108 262H218L212 274H116ZM372 262H262L268 274H364Z" />
                <path d="M212 312H268V386H212ZM206 302H274V312H206Z" />
                <path d="M128 296H200M126 308H200M280 296H352M280 308H354" strokeDasharray="4 6 9 5" />
                {each([172, 308], (x) => (
                    <path
                        d={`M${x - 12} 386V344H${x + 12}V386ZM${x - 8} 344V330Q${x} 320 ${x + 8} 330V344ZM${x - 5} 324V314H${x + 5}V324ZM${x} 358V386`}
                    />
                ))}
                <path d="M229 376L234 214L240 196L246 214L251 376Z" />
                <path d="M234 214H246M240 228V234M237 244H243M240 254V262M237 272H243M240 282V290M237 300H243M240 310V318M237 328H243M240 338V346" />
                <path d="M222 376H258V386H222Z" />
                <Ground />
            </>
        ),
    },
    aswan: {
        governorate: 'Aswan',
        landmark: 'The temple of Abu Simbel',
        scene: (
            <>
                <path d="M88 386Q96 250 146 214Q190 196 240 196Q290 196 334 214Q384 250 392 386Z" />
                <path d="M118 386L132 236H348L362 386Z" />
                <path d="M132 248H348" />
                <path d="M140 242H342" strokeDasharray="3 6" />
                {each([153, 197, 283, 327], (x) => (
                    <g transform={`translate(${x} 284)`}>
                        <path d="M-7 0L-6 -20Q0 -26 6 -20L7 0Z" />
                        <path d="M-13 22L-10 0Q0 -8 10 0L13 22Z" />
                        <path d="M-14 22H14L15 56H-15Z" />
                        <path d="M-17 56H17V68H-17ZM-15 68H-2V102H-15ZM2 68H15V102H2Z" />
                        <path d="M-4 8H-3M3 8H4M-3 15H3M-8 30V52M8 30V52" />
                    </g>
                ))}
                <path d="M226 386V318H254V386Z" />
                <path d="M230 308V276H250V308Z" />
                <circle cx="240" cy="282" r="3" />
                <path d="M240 288V304" />
                <Ground />
            </>
        ),
    },
    'new-valley': {
        governorate: 'New Valley',
        landmark: 'The White Desert',
        scene: (
            <>
                <path d="M172 262Q170 216 240 196Q312 206 310 256Q304 284 262 280Q252 322 278 378H202Q230 322 218 282Q178 288 172 262Z" />
                <path
                    d="M182 246Q214 236 246 244T302 240M180 262Q210 254 238 262T304 258M222 300Q240 306 257 300M220 328Q240 334 258 328M212 354Q240 362 268 354"
                    fill="none"
                />
                <path d="M320 378Q328 354 322 340Q306 334 314 316Q334 304 352 318Q368 316 372 330Q356 334 354 342Q352 360 366 378Z" />
                <path d="M322 326Q336 320 350 328" fill="none" />
                <path d="M104 378Q110 344 128 338Q150 342 158 378Z" />
                <path d="M116 360Q130 354 146 362" fill="none" />
                <path d="M88 384Q140 370 200 380T310 378T392 384" fill="none" />
                <path d="M112 398Q160 388 210 396T340 394" fill="none" />
            </>
        ),
    },
};
