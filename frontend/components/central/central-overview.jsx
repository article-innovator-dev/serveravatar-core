import { getTranslations } from "next-intl/server";
import {
  BellRing,
  Braces,
  BriefcaseBusiness,
  Cable,
  Check,
  Cloud,
  CloudUpload,
  Headset,
  LayoutGrid,
  Minus,
  Palette,
  PanelsTopLeft,
  Scale,
  ScanSearch,
  ShieldCheck,
  Sparkles,
  Store,
  Users,
} from "lucide-react";
import { cn } from "@/lib/utils";
import { PANEL_CARD } from "@/lib/theme/card-chrome";
import { getBranding } from "@/lib/branding/get-branding";
import { Card, CardAction, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { CentralScene } from "@/components/illustrations/steel/central-scene";
import { EntryToggle } from "@/components/central/entry-toggle";

const BENEFITS = [
  ["servers", LayoutGrid],
  ["create", CloudUpload],
  ["team", Users],
  ["clients", BriefcaseBusiness],
  ["alerts", BellRing],
  ["signIn", ShieldCheck],
  ["connections", Cable],
  ["cloudflare", Cloud],
  ["api", Braces],
];

const ADDONS = [
  ["whiteLabel", Palette],
  ["wpToolkit", PanelsTopLeft],
  ["logMonitoring", ScanSearch],
  ["hostingCare", Headset],
];

const TILE = "min-w-0 p-5 shadow-[inset_-1px_0_0_var(--border),inset_0_-1px_0_var(--border)]";
const ACCENT = "text-[var(--primary-700,var(--primary))] dark:text-primary";
const CORNER = "pointer-events-none absolute size-4 border-primary";

function SectionCard({ icon, title, note, children }) {
  return (
    <Card className={cn("gap-0 pb-0", PANEL_CARD)}>
      <CardHeader className="border-b">
        <CardTitle icon={icon} as="h2">{title}</CardTitle>
        {note ? (
          <CardAction className="self-center font-mono text-xs text-muted-foreground uppercase max-sm:hidden">{note}</CardAction>
        ) : null}
      </CardHeader>
      <CardContent className="p-0">{children}</CardContent>
    </Card>
  );
}

function Included({ yes, label }) {
  const Icon = yes ? Check : Minus;
  return (
    <>
      <Icon className={cn("mt-0.5 size-4", yes ? "text-success" : "text-muted-foreground/60")} aria-hidden />
      <span className="sr-only">{label}</span>
    </>
  );
}

export async function CentralOverview({ hostname, hidden }) {
  const [t, tCentral, { name: brand }] = await Promise.all([
    getTranslations("centralPage"),
    getTranslations("central"),
    getBranding(),
  ]);
  const yes = <Included yes label={t("compare.yes")} />;
  const no = <Included label={t("compare.no")} />;

  const rows = [
    [t("compare.servers.label"), t("compare.servers.panel"), t("compare.servers.central")],
    [t("compare.sites.label"), yes, yes],
    [t("compare.people.label"), t("compare.people.panel"), t("compare.people.central")],
    [t("compare.alerts.label"), no, yes],
    [t("compare.addons.label"), no, t("compare.addons.central")],
    [t("compare.help.label"), t("compare.help.panel"), t("compare.help.central")],
    [t("compare.runs.label"), t("compare.runs.panel"), t("compare.runs.central", { brand })],
    [t("compare.price.label"), t("compare.price.panel"), t("compare.price.central")],
  ];

  return (
    <div className="space-y-6">
      <section className="relative overflow-hidden rounded-2xl bg-hero">
        <div className="bg-hero-grid pointer-events-none absolute inset-0" />
        <span aria-hidden className={cn(CORNER, "top-1.5 left-1.5 border-t-2 border-l-2")} />
        <span aria-hidden className={cn(CORNER, "right-1.5 bottom-1.5 border-r-2 border-b-2")} />
        <div className="relative grid items-center gap-x-8 gap-y-6 px-5 py-6 md:px-8 @4xl/page:grid-cols-[1.05fr_1fr]">
          <div className="min-w-0">
            <span className={cn("inline-flex h-6 items-center gap-2 rounded-[2px] px-2 font-mono text-xs font-medium uppercase ring-1 ring-primary/50", ACCENT)}>
              <span aria-hidden className="size-1.5 bg-primary" />
              {t("hero.badge")}
            </span>
            <h1 className="mt-4 text-3xl leading-tight [word-break:auto-phrase] font-semibold tracking-tight text-balance @5xl/page:text-4xl">
              {t("hero.one")} <span className={ACCENT}>{t("hero.all")}</span>
            </h1>
            <p className="mt-4 max-w-xl text-sm leading-relaxed text-[var(--hero-muted)] @5xl/page:text-base">{t("hero.text", { brand })}</p>
            <ul className="mt-5 flex flex-wrap gap-x-5 gap-y-2 text-sm">
              {[t("hero.sites"), t("hero.free"), t("hero.optional")].map((fact) => (
                <li key={fact} className="flex items-center gap-1.5">
                  <Check className="size-4 shrink-0 text-success" aria-hidden />
                  {fact}
                </li>
              ))}
            </ul>
          </div>
          <CentralScene
            central={tCentral("title")}
            server={
              hostname
                ? t.rich("hero.thisServer", { hostname, host: (name) => <span className="truncate">{name}</span> })
                : t("compare.panel")
            }
            className="mx-auto w-full max-w-[540px]"
          />
        </div>
      </section>

      <SectionCard icon={Sparkles} title={t("benefits.title")} note={t("benefits.note")}>
        <ul className="-mr-px -mb-px grid @xl/page:grid-cols-2 @4xl/page:grid-cols-3">
          {BENEFITS.map(([key, Icon]) => (
            <li key={key} className={cn(TILE, "flex gap-3.5")}>
              <Icon className={cn("mt-px size-5 shrink-0", ACCENT)} aria-hidden />
              <div className="min-w-0">
                <h3 className="text-sm font-semibold">{t(`benefits.${key}.title`)}</h3>
                <p className="mt-1.5 text-sm leading-relaxed text-muted-foreground">{t(`benefits.${key}.text`)}</p>
              </div>
            </li>
          ))}
        </ul>
      </SectionCard>

      <SectionCard icon={Store} title={t("addons.title")} note={t("addons.note")}>
        <ul className="-mr-px -mb-px grid @xl/page:grid-cols-2 @4xl/page:grid-cols-4">
          {ADDONS.map(([key, Icon]) => (
            <li key={key} className={TILE}>
              <Icon className={cn("size-5", ACCENT)} aria-hidden />
              <h3 className="mt-3 text-sm font-semibold">{t(`addons.${key}.title`)}</h3>
              <p className="mt-1.5 text-sm leading-relaxed text-muted-foreground">{t(`addons.${key}.text`)}</p>
            </li>
          ))}
        </ul>
      </SectionCard>

      <SectionCard icon={Scale} title={t("compare.title")}>
        <Table className="table-fixed">
          <TableHeader>
            <TableRow>
              <TableHead className="w-[36%] sm:px-5"><span className="sr-only">{t("compare.feature")}</span></TableHead>
              <TableHead className="sm:px-5">{t("compare.panel")}</TableHead>
              <TableHead className="bg-primary/5 sm:px-5">{tCentral("title")}</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {rows.map(([label, panel, central]) => (
              <TableRow key={label}>
                <th scope="row" className="px-2 py-3 text-left align-top font-normal sm:px-5">{label}</th>
                <TableCell className="py-3 align-top whitespace-normal text-muted-foreground sm:px-5">{panel}</TableCell>
                <TableCell className="bg-primary/5 py-3 align-top font-medium whitespace-normal sm:px-5">{central}</TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </SectionCard>

      <Card className={PANEL_CARD}>
        <CardContent className="flex flex-wrap items-center justify-between gap-x-6 gap-y-3">
          <p className="min-w-0 flex-1 basis-80 text-sm text-muted-foreground">
            <span className="font-medium text-foreground">{t("closing.title")}</span> {t("closing.text")}
          </p>
          <EntryToggle hidden={hidden} />
        </CardContent>
      </Card>
    </div>
  );
}
