import { notFound } from "next/navigation"
import pages from "@/lib/seo-pages.json"
import { seo, site, serialize, business } from "@/lib/seo"
import { Navigation } from "@/components/navigation"
import { ContactForm } from "@/components/contact-form"
import { SeoLinks } from "@/components/seo-links"

export function generateStaticParams() {
  return pages.map(page => ({slug: page.slug}))
}

export async function generateMetadata({params}: {params: Promise<{slug: string}>}) {
  const {slug} = await params
  const page = pages.find(item => item.slug === slug)
  return page ? seo("/" + slug + "/", page.title, page.description) : {}
}

export default async function ResourcePage({params}: {params: Promise<{slug: string}>}) {
  const {slug} = await params
  const page = pages.find(item => item.slug === slug)
  if (!page) notFound()
  const path = "/" + slug + "/"
  const data = {
    "@context": "https://schema.org",
    "@graph": [
      business,
      {
        "@type": page.group === "Guides" ? "Article" : "Service",
        "@id": site + path + "#content",
        name: page.h1, headline: page.h1, description: page.description,
        url: site + path, inLanguage: "en-IN",
        image: site + "/" + page.image + "-1024.webp",
        ...(page.group === "Guides" ? {author: {"@id": site + "/#business"}, publisher: {"@id": site + "/#business"}} :
          {provider: {"@id": site + "/#business"}, areaServed: {"@type": "City", name: "Hyderabad"}})
      },
      {
        "@type": "BreadcrumbList",
        itemListElement: [
          {"@type": "ListItem", position: 1, name: "Home", item: site + "/"},
          {"@type": "ListItem", position: 2, name: page.h1, item: site + path}
        ]
      },
      {
        "@type": "FAQPage", mainEntity: page.faq.map(([question,answer]) => ({
          "@type": "Question", name: question,
          acceptedAnswer: {"@type": "Answer", text: answer}
        }))
      }
    ]
  }
  return <div className="studio seo-page">
    <script type="application/ld+json" dangerouslySetInnerHTML={{__html:serialize(data)}}/>
    <Navigation/>
    <main>
      <header className="chapter seo-intro">
        <nav aria-label="Breadcrumb"><a href="/">Home</a> / <span>{page.h1}</span></nav>
        <h1>{page.h1}</h1>
        <p>{page.description}</p>
        <a className="ink" href="#enquiry">Discuss your photography</a>
      </header>
      <figure className="seo-photo">
        <img src={"/" + page.image + "-1024.webp"}
          srcSet={"/" + page.image + "-640.webp 640w, /" + page.image + "-1024.webp 1024w"}
          sizes="(max-width: 760px) 100vw, 70vw" width="1024" height="1024"
          alt={page.image === "family-portrait-outdoor-session" ? "Family portrait outdoors from the Rashmi Photography public portfolio" :
            page.image === "bride-portrait-natural-light" ? "Bridal portrait in natural light from the Rashmi Photography public portfolio" :
            page.image === "wedding-reception-dance-floor" ? "Wedding reception photograph from the Rashmi Photography public portfolio" :
            page.image === "aerial-view-of-couple-walking-on-beach-with-golden" ? "Couple walking along a beach from the Rashmi Photography public portfolio" :
            "Wedding couple portrait from the Rashmi Photography public portfolio"} loading="lazy"/>
        <figcaption>From the public Rashmi Photography portfolio.</figcaption>
      </figure>
      <article className="chapter seo-copy">
        {page.sections.map(([heading,text]) => <section key={heading}><h2>{heading}</h2><p>{text}</p></section>)}
        <section><h2>Questions before booking</h2>
          {page.faq.map(([question,answer]) => <details key={question}><summary>{question}</summary><p>{answer}</p></details>)}
        </section>
        <p><a className="ink" href="/#packages">View current photography packages</a></p>
        <p><a className="ink" href="/#gallery">Explore the public gallery</a></p>
      </article>
      <SeoLinks/>
      <section id="enquiry" className="spread">
        <div><h2>Tell us about your plans</h2><p>Share your date, venue and coverage needs with the studio.</p>
          <a href="tel:+919705997571">+91 97059 97571</a></div>
        <ContactForm/>
      </section>
    </main>
    <footer><a className="brand" href="/">Rashmi Photography</a><SeoLinks compact/>
      <a href="mailto:contactus@rashmiphotography.com">contactus@rashmiphotography.com</a>
    </footer>
  </div>
}
