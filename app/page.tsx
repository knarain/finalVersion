import {business, site, serialize} from "@/lib/seo"
import {SeoLinks} from "@/components/seo-links"
import { Navigation } from "@/components/navigation"
import { Gallery } from "@/components/gallery"
import { PackagesGrid } from "@/components/packages-grid"
import { ContactForm } from "@/components/contact-form"
import { BackToTop } from "@/components/back-to-top"
import { Hero, Photo, Statistics } from "@/components/editorial"
import { Instagram, Facebook, Youtube, MessageCircle } from "lucide-react"

function SocialLinks() {
  return <div className="social-links">
    <a href="https://youtube.com/@rashmiphotography?si=AaUCRFkec7PewHUG" aria-label="YouTube" target="_blank" rel="noopener noreferrer"><Youtube size={20} /></a>
    <a href="https://www.facebook.com/share/19j5FHKjvb/?mibextid=wwXIfr" aria-label="Facebook" target="_blank" rel="noopener noreferrer"><Facebook size={20} /></a>
    <a href="https://www.instagram.com/rashmiphotographyofficial?igsh=dWZ3MTRxZDVmYncz" aria-label="Instagram" target="_blank" rel="noopener noreferrer"><Instagram size={20} /></a>
    <a href="https://whatsapp.com/channel/0029Vb47gNW0gcfI1DfXZl09" aria-label="WhatsApp" target="_blank" rel="noopener noreferrer"><MessageCircle size={20} /></a>
  </div>
}

function ContactLinks() {
  return <address>
    <a href="tel:+919705997571">+91 9705 997 571</a>
    <a href="mailto:contactus@rashmiphotography.com">contactus@rashmiphotography.com</a>
    Hyderabad &amp; Bengaluru, India
    <SocialLinks />
  </address>
}

export default function HomePage() {
  return <div className="studio">
    <script type="application/ld+json" dangerouslySetInnerHTML={{__html: serialize({
      "@context": "https://schema.org", "@graph": [business, {
        "@type": "WebSite", "@id": site + "/#website", url: site + "/",
        name: "Rashmi Photography", inLanguage: "en-IN", publisher: {"@id": site + "/#business"}
      }]
    })}}/>
    <Navigation />
    <main>
      <Hero />
      <section className="spread intro">
        <div className="pair"><Photo index={1}/><Photo index={2}/></div>
        <div><span className="eyebrow">Rashmi Photography</span>
          <h2>Every Frame<br/>Has a <em>Story.</em></h2>
          <p>Based in Hyderabad, Rashmi Photography captures weddings, engagements, pre-wedding celebrations and family milestones through candid photography, traditional photography and cinematic storytelling.</p>
          <p>From intimate ceremonies to grand Telugu weddings, our team documents the people, emotions and traditions that make every celebration personal.</p>
          <a className="ink" href="/#about">Meet the artist</a>
        </div>
      </section>
      <section className="spread" id="about">
        <Photo index={3}/>
        <div><span className="eyebrow">The artist behind the lens</span>
          <h2>Hello, I’m <em>Rohan.</em></h2>
          <p>I'm a passionate photographer based in Hyderabad, India, driven by an endless fascination with light, emotion, and human stories. Through my lens, I seek to capture not just moments—but the essence of people, places, and experiences that make them timeless. Every photograph is an opportunity to turn everyday life into a piece of art that resonates long after it’s seen.</p>
<p>Established in 2014, Rashmi Photography began as a personal creative pursuit and has since blossomed into a full-fledged photography studio. Our team combines artistic vision with technical precision, blending backgrounds in software engineering and visual storytelling to craft images that speak volumes. From intimate portraits to large-scale events, our work focuses on authenticity, emotion, and elegance—creating memories that last a lifetime.</p>
<p>At Rashmi Photography, every frame tells a story. Whether capturing the laughter of a family, the beauty of a wedding, or the energy of a city street—we aim to preserve the soul behind every scene. Based in Hyderabad, we continue to redefine the art of photography with creativity, compassion, and commitment.</p>
          <Statistics/>
          <a className="ink" href="/#contact">Let’s work together</a>
        </div>
      </section>
      <section className="chapter" id="portfolio">
        <h2>Stories We’ve <em>Captured</em></h2>
        <p>A collection of moments, emotions and memories.</p>
        <div className="portfolio">{[2,0,4,1].map(i => <Photo key={i} index={i}/>)}</div>
        <Gallery />
      </section>
      <aside className="interlude">
        <Photo index={3}/>
        <blockquote>Some moments last a lifetime.<br/>Others deserve to be captured.</blockquote>
        <a className="ink" href="/#contact">Tell us your story</a>
      </aside>
      <section className="chapter" id="packages">
        <h2>The Photography <em>Collections</em></h2>
        <p>Thoughtfully curated experiences for your most meaningful celebrations.</p>
        <PackagesGrid />
      </section>
      <SeoLinks/>
      <section className="spread" id="contact">
        <div><span className="eyebrow">Enquiries</span>
          <h2>Let’s Create<br/>Something <em>Beautiful.</em></h2>
          <ContactLinks />
          <p>I typically respond to inquiries within 24 hours. For urgent requests, feel free to call or WhatsApp directly.</p>
        </div>
        <ContactForm/>
      </section>
    </main>
    <footer>
      <div><a href="/#home" className="brand">Rashmi<small>Photography</small></a>
      <p>Capturing Happiness, one frame at a time.</p></div>
      <nav>{["Home","About","Gallery","Packages","Contact"].map(label =>
        <a key={label} href={label === "Gallery" ? "/#gallery" : "#"+label.toLowerCase()}>{label}</a>)}<a href="/login">Client Login</a></nav>
      <SeoLinks compact/>
      <ContactLinks/>
      <small>&copy; {new Date().getFullYear()} Rashmi Photography. All rights reserved.</small>
    </footer>
    <BackToTop/>
  </div>
}
