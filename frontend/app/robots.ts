import type { MetadataRoute } from "next";
import { SITE } from "@/lib/server";

export default function robots(): MetadataRoute.Robots {
  const hidden = ["admin", "dashboard", "profile", "billing", "attempts", "login", "reset-password", "verify-email"];
  return { rules: { userAgent: "*", allow: "/", disallow: ["/api/", ...hidden.map((p) => `/*/${p}`)] }, sitemap: `${SITE}/sitemap.xml` };
}
