import { Suspense } from "react";
import { Loading } from "@/components/ui";
import type { P } from "@/lib/page";
import { meta, serverT } from "@/lib/server";
import { FlashcardsPage } from "@/views/flashcards";

export async function generateMetadata({ params }: P) {
  const { locale } = await params;
  const t = await serverT(locale);
  return meta(locale, "/flashcards", t("nav.flashcards"), t("nav.flashcards.meta"));
}
export default function Page() {
  return <Suspense fallback={<Loading />}><FlashcardsPage /></Suspense>;
}
