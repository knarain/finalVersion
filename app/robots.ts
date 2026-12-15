import type {MetadataRoute} from "next"
import {site, staging} from "@/lib/seo"

export const dynamic = "force-static"
export default function robots(): MetadataRoute.Robots {
  return {
    rules: { userAgent: "*", ...(staging ? {disallow: "/"} : {
      allow: "/", disallow: ["/admin/", "/login/", "/albums/", "/backend/", "/api/"]
    })},
    sitemap: site + "/sitemap.xml"
  }
}
