import { cn } from "@/lib/utils";
import { cuboid, line, projector } from "@/lib/geometry/cuboid";
import { Part } from "@/components/illustrations/steel/part";

const P = projector(0, 0);
P.origin = "central";

const HUB = { x: 0, y: 0, z: 0, w: 136, d: 136, h: 56 };
const SERVER = { z: 0, w: 122, d: 92, h: 34 };
const LEFT = { x: 64, y: 348, ...SERVER };
const MINE = { x: 214, y: 214, ...SERVER };
const RIGHT = { x: 348, y: 80, ...SERVER };
const APP = { w: 30, d: 30, h: 9 };
const APP_SPOTS = [[10, 12], [47, 12], [84, 12], [10, 50], [47, 50]];
const TRACES = [
  [[66, 136], [66, 330], [96, 348]],
  [[136, 136], [214, 214]],
  [[136, 66], [396, 66], [396, 80]],
];
const BARS = [9, 15, 12, 20, 16, 23, 18, 25];

const VIEW = { x: -350, y: -112, w: 700, h: 486 };

function Server({ spec, apps, mine = false }) {
  const box = cuboid(P, spec);
  const led = cn("sv-led", !mine && "is-off");
  return (
    <g>
      {mine ? <path d={cuboid(P, { ...spec, x: spec.x - 11, y: spec.y - 11, w: spec.w + 22, d: spec.d + 22, h: 0 }).top} className="sv-ring" /> : null}
      <Part box={box} r={9}>
        <g transform={box.leftT}>
          <rect x="9" y="10" width={spec.w - 18} height="14" rx="2.5" fill="url(#cs-glass)" className="sv-glass" />
          <rect x="15" y="16.3" width={spec.w * 0.34} height="1.5" rx="0.75" className={led} />
        </g>
        <g transform={box.rightT}>
          <rect x="26" y="8" width={spec.d - 36} height={spec.h - 16} rx="3" fill="url(#cs-perf)" />
          <rect x="9" y="11" width="10" height="2" rx="1" className={led} />
          <rect x="9" y="19" width="10" height="2" rx="1" className={led} />
        </g>
      </Part>
      {APP_SPOTS.slice(0, apps).map(([x, y]) => {
        const app = cuboid(P, { x: spec.x + x, y: spec.y + y, z: spec.h, ...APP });
        return (
          <Part key={`${x}-${y}`} box={app} r={4} shadow={false}>
            <g transform={app.leftT}>
              <rect x="5" y="3.4" width="13" height="2.2" rx="1.1" className={led} />
            </g>
          </Part>
        );
      })}
    </g>
  );
}

function Hub() {
  const box = cuboid(P, HUB);
  const { w, d, h } = HUB;
  return (
    <Part box={box} r={16}>
      <g transform={box.leftT}>
        <rect x="12" y="13" width={w - 24} height="30" rx="4" fill="url(#cs-glass)" className="sv-glass" />
        {BARS.map((bar, i) => (
          <rect key={i} x={21 + i * 12} y={39 - bar} width="6" height={bar} rx="1" className="sv-led" />
        ))}
      </g>
      <g transform={box.rightT}>
        <rect x="42" y="11" width={d - 56} height={h - 22} rx="4" fill="url(#cs-perf)" />
        {[0, 1, 2].map((i) => (
          <rect key={i} x="13" y={15 + i * 11} width="17" height="2.4" rx="1.2" className="sv-led" />
        ))}
      </g>
      <g transform={box.topT}>
        <rect x="15" y="15" width={w - 30} height={d - 30} rx="10" fill="url(#cs-perf)" opacity="0.65" />
        <circle cx={w / 2} cy={d / 2} r="40" className="sv-core" />
        <circle cx={w / 2} cy={d / 2} r="29" className="sv-core is-dashed" />
        <circle cx={w / 2} cy={d / 2} r="10" className="sv-glow" />
      </g>
    </Part>
  );
}

function place(x, y, z) {
  const [sx, sy] = P(x, y, z);
  return { left: `${(((sx - VIEW.x) / VIEW.w) * 100).toFixed(2)}%`, top: `${(((sy - VIEW.y) / VIEW.h) * 100).toFixed(2)}%` };
}

function Label({ at, children }) {
  return (
    <span
      style={place(...at)}
      className="absolute flex max-w-[80%] -translate-x-1/2 items-center gap-1.5 rounded-[2px] border border-primary/70 bg-card px-2 py-1 font-mono text-xs leading-none text-foreground"
    >
      <span className="size-1.5 shrink-0 bg-primary" />
      <span className="flex min-w-0 overflow-hidden py-0.5 whitespace-pre">{children}</span>
    </span>
  );
}

export function CentralScene({ central, server, className }) {
  return (
    <div className={cn("relative", className)} aria-hidden="true">
      <svg viewBox={`${VIEW.x} ${VIEW.y} ${VIEW.w} ${VIEW.h}`} className="block w-full" focusable="false">
        <defs>
          <linearGradient id="sv-sheen" x1="0" y1="1" x2="1" y2="0">
            <stop offset="0.35" stopColor="#fff" stopOpacity="0" />
            <stop offset="0.5" stopColor="#fff" stopOpacity="0.07" />
            <stop offset="0.65" stopColor="#fff" stopOpacity="0" />
          </linearGradient>
          <linearGradient id="cs-glass" x1="0" y1="0" x2="0" y2="1">
            <stop className="sv-m-glass0" offset="0" stopColor="#0d1512" />
            <stop className="sv-m-glass1" offset="1" stopColor="#0a2a1b" />
          </linearGradient>
          <pattern id="cs-perf" width="7" height="7" patternUnits="userSpaceOnUse">
            <circle cx="3.5" cy="3.5" r="1.4" fill="#101215" className="sv-m-perf" />
          </pattern>
          <filter id="sv-soft" x="-40%" y="-40%" width="180%" height="180%">
            <feGaussianBlur stdDeviation="9" />
          </filter>
        </defs>
        {TRACES.map((points, i) => {
          const d = line(...points.map(([x, y]) => P(x, y, 0)));
          return (
            <g key={i}>
              <path d={d} className="sv-trace" />
              <path d={d} className="sv-trace is-live" />
            </g>
          );
        })}
        <Hub />
        <Server spec={RIGHT} apps={3} />
        <Server spec={LEFT} apps={4} />
        <Server spec={MINE} apps={5} mine />
      </svg>
      <Label at={[HUB.w / 2, HUB.d / 2, 152]}>{central}</Label>
      <Label at={[MINE.x + MINE.w / 2, MINE.y + MINE.d / 2, -62]}>{server}</Label>
    </div>
  );
}
