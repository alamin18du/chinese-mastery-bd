"use client";
import { useEffect } from "react";
import { Button, Empty } from "@/components/ui";
import { useI18n } from "@/lib/i18n";

export default function ErrorPage({ error, reset }: { error: Error; reset: () => void }) {
  const { t } = useI18n();
  useEffect(() => console.error(error), [error]);
  return <main className="mx-auto max-w-lg p-8"><Empty title={t("error.unknown")}><Button className="mt-4" onClick={reset}>{t("common.retry")}</Button></Empty></main>;
}
