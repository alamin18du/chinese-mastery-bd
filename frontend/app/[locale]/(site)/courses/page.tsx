import type { P } from "@/lib/page";
import { guest, meta, serverT } from "@/lib/server";
import { CourseList } from "@/views/courses";

export async function generateMetadata({ params }: P) {
  const { locale } = await params;
  const t = await serverT(locale);
  return meta(locale, "/courses", t("nav.courses"), t("nav.courses.meta"));
}
export default async function Page() {
  return <CourseList initial={(await guest("/courses")) as never} />;
}
