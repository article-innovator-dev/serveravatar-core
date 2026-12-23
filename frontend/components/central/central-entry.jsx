import { useLinkStatus } from "next/link";
import { usePathname } from "next/navigation";
import { useTranslations } from "next-intl";
import { Loader2, Waypoints } from "lucide-react";
import Link from "@/components/ui/app-link";
import { cn } from "@/lib/utils";
import { NAV_ITEM_CLASS } from "@/lib/navigation";
import { useUnsaved } from "@/components/ui/unsaved-guard";
import { SidebarFooter, SidebarMenu, SidebarMenuButton, SidebarMenuItem, useSidebar } from "@/components/ui/sidebar";

const HREF = "/central";

function EntryIcon() {
  const { pending } = useLinkStatus();
  const Icon = pending ? Loader2 : Waypoints;
  return <Icon className={cn("size-[18px]", pending && "animate-spin")} aria-hidden />;
}

export function CentralEntry() {
  const t = useTranslations("centralPage");
  const tCentral = useTranslations("central");
  const tCommon = useTranslations("common");
  const active = usePathname() === HREF;
  const { state, isMobile, setOpenMobile } = useSidebar();
  const { guardNavigation } = useUnsaved();

  function go(event) {
    const close = () => isMobile && setOpenMobile(false);
    if (!active && guardNavigation(HREF, close)) {
      event.preventDefault();
      return;
    }
    close();
  }

  if (state === "collapsed" && !isMobile) {
    return (
      <SidebarFooter className="border-t">
        <SidebarMenu>
          <SidebarMenuItem>
            <SidebarMenuButton
              asChild
              isActive={active}
              tooltip={`${tCentral("title")} · ${tCommon("soon")}`}
              className={NAV_ITEM_CLASS}
              onClick={go}
            >
              <Link href={HREF} prefetch={false} aria-label={tCentral("title")}>
                <EntryIcon />
              </Link>
            </SidebarMenuButton>
          </SidebarMenuItem>
        </SidebarMenu>
      </SidebarFooter>
    );
  }

  return (
    <SidebarFooter className="border-t">
      <Link
        href={HREF}
        prefetch={false}
        aria-current={active ? "page" : undefined}
        onClick={go}
        className={cn(
          "flex items-center gap-3 rounded-[2px] border bg-card p-2.5 transition-colors hover:border-primary focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ring",
          active && "border-primary/70",
        )}
      >
        <span className="flex size-9 shrink-0 items-center justify-center rounded-[2px] border border-primary/60 text-[var(--primary-700,var(--primary))] dark:text-primary">
          <EntryIcon />
        </span>
        <span className="min-w-0 flex-1">
          <span className="flex items-center gap-2">
            <span className="truncate text-sm font-semibold">{tCentral("title")}</span>
            <span className="shrink-0 rounded-[2px] bg-primary/15 px-1.5 font-mono text-xs leading-[18px] font-medium text-[var(--primary-700,var(--primary))] uppercase dark:text-primary">
              {tCommon("soon")}
            </span>
          </span>
          <span className="mt-0.5 block truncate text-xs text-muted-foreground">{t("entry.hint")}</span>
        </span>
      </Link>
    </SidebarFooter>
  );
}
