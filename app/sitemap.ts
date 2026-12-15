import type { MetadataRoute } from "next"
import pages from "@/lib/seo-pages.json"
import {site, staging} from "@/lib/seo"

export const dynamic = "force-static"
export default function sitemap(): MetadataRoute.Sitemap {
  return staging ? [] : ["/", ...pages.map(page => "/" + page.slug + "/")].map(path => ({url:site + path}))
}
