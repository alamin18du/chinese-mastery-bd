"use client";
import { Empty, LinkButton } from "@/components/ui";
import { useI18n } from "@/lib/i18n";

export default function NotFound() {
  const { t } = useI18n();
  return <Empty title={t("error.notFound")}><p>{t("error.notFoundText")}</p><LinkButton href="/" className="mt-4">{t("error.home")}</LinkButton></Empty>;
}
