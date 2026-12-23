import { NextResponse, type NextRequest } from "next/server";
import { LOCALES, DEFAULT_LOCALE } from "@/lib/locales";

const FILES = ["/robots.txt", "/sitemap.xml", "/og.png", "/icon.svg", "/favicon.ico"];

/** Sends addresses without a language, such as /pricing, to the visitor's language. */
export function proxy(req: NextRequest) {
  const { pathname } = req.nextUrl;
  if (LOCALES.some((l) => pathname === `/${l}` || pathname.startsWith(`/${l}/`))) return;
  // Anything else with a dot is a file. Only these exist; probes such as /.env get a plain 404.
  if (pathname.includes(".")) return FILES.includes(pathname) ? undefined : new NextResponse("Not found", { status: 404 });
  const saved = req.cookies.get("locale")?.value;
  const wanted = req.headers.get("accept-language")?.toLowerCase() ?? "";
  const first = wanted.split(",")[0];
  const guess = first.startsWith("bn") ? "bn" : /^zh-(tw|hk|hant)/.test(first) ? "zh-TW" : first.startsWith("zh") ? "zh-CN" : DEFAULT_LOCALE;
  const locale = LOCALES.find((l) => l === saved) ?? guess;
  const url = req.nextUrl.clone();
  url.pathname = `/${locale}${pathname === "/" ? "" : pathname}`;
  return NextResponse.redirect(url);
}

export const config = { matcher: ["/((?!api|sanctum|storage|_next/).*)"] };
