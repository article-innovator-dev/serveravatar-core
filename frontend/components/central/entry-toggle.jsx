"use client";

import { useState } from "react";
import { useTranslations } from "next-intl";
import { toast } from "sonner";
import { Eye, EyeOff, Loader2 } from "lucide-react";
import { setCentralEntryHidden } from "@/lib/api/central";
import { apiMessage } from "@/lib/api/error-message";
import { useRefresh } from "@/hooks/use-refresh";
import { Button } from "@/components/ui/button";

export function EntryToggle({ hidden }) {
  const t = useTranslations("centralPage");
  const { refreshAndWait } = useRefresh();
  const [pending, setPending] = useState(false);

  async function toggle() {
    setPending(true);
    try {
      await setCentralEntryHidden(!hidden);
      await refreshAndWait();
      toast.success(hidden ? t("shown") : t("hidden"));
    } catch (error) {
      toast.error(apiMessage(error, t("failed")));
    } finally {
      setPending(false);
    }
  }

  const Icon = pending ? Loader2 : hidden ? Eye : EyeOff;

  return (
    <Button type="button" variant="ghost" size="sm" onClick={toggle} disabled={pending} className="text-muted-foreground">
      <Icon className={pending ? "animate-spin" : undefined} aria-hidden />
      {hidden ? t("show") : t("hide")}
    </Button>
  );
}
