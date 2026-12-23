import { notFound, redirect } from "next/navigation";
import { getTranslations } from "next-intl/server";
import { getCentralStatus } from "@/lib/admin/get-central";
import { getCurrentUser } from "@/lib/auth/get-current-user";
import { getServerFacts } from "@/lib/server/get-server-facts";
import { CentralOverview } from "@/components/central/central-overview";
import { PageCrumb } from "@/components/sections/page-crumb";

export const dynamic = "force-dynamic";

export async function generateMetadata() {
  const t = await getTranslations("central");
  return { title: t("title") };
}

export default async function CentralPage() {
  const user = await getCurrentUser();
  if (!user?.is_admin) notFound();

  const [{ data }, facts, t] = await Promise.all([getCentralStatus(), getServerFacts(), getTranslations("central")]);
  // Connected panels have the real thing, and may carry a reseller's brand.
  if (data?.central?.enabled) redirect("/admin/central");

  return (
    <>
      <PageCrumb>{t("title")}</PageCrumb>
      <CentralOverview hostname={facts?.hostname} hidden={Boolean(data?.central?.entry_hidden)} />
    </>
  );
}
