import {seo} from "@/lib/seo"

export const metadata=seo("/privacy-policy/","Privacy Policy | Rashmi Photography","How Rashmi Photography handles enquiries, account information and photographs shared through its website.")

export default function PrivacyPolicy(){
  return <main className="cookie-policy">
    <a href="/">Back to Rashmi Photography</a>
    <h1>Privacy Policy</h1>
    <p>Last updated: 17 December 2026</p>
    <p>This policy explains information handled through the Rashmi Photography website, including enquiries, sign-in and event photo galleries. For questions about your information or photographs, contact us using the details below.</p>
    <h2>Information you provide</h2>
    <p>Our enquiry form collects your name, email address, phone number, event type, event date and message. Account and protected album features process sign-in information and access credentials. Albums contain uploaded photographs, filenames and any captions supplied with them.</p>
    <h2>How information is used</h2>
    <p>Enquiry details help us respond to your request and discuss photography services. Account and album information supports authentication, gallery access, photo delivery and the permissions configured for an album. Browser storage also supports these functions and interface preferences.</p>
    <h2>Photographs and album sharing</h2>
    <p>Public albums and public website photographs can be viewed by visitors. Password-protected albums require the existing album authentication flow. Access and download availability depend on album settings. Sharing an album link or its credentials can give other people access; please share them only with intended recipients.</p>
    <p>For a concern about a photograph appearing in an album or on the public website, send us the relevant page link and enough information to identify the photograph. Avoid including passwords or access tokens.</p>
    <h2>Hosting and external services</h2>
    <p>The website and its PHP backend are hosted on Hostinger. Hosting infrastructure may process technical request information to deliver and secure the service. Following links to WhatsApp, social networks or other external websites takes you to services with their own privacy practices.</p>
    <h2>Cookies and browser storage</h2>
    <p>See our <a href="/cookie-policy/">Cookie Policy</a> for sign-in cookies, local storage and browser controls. No analytics or advertising tracking scripts are currently integrated into this website frontend.</p>
    <h2>Retention and requests</h2>
    <p>Photo delivery and retention arrangements may depend on your photography booking. Contact us to confirm the retention period for your event, or to request access, correction or deletion of information associated with you. We may need to verify your identity or authority over an album before acting on a request. This website does not provide automatic deletion of all server records when browser storage is cleared.</p>
    <h2>Children and event photographs</h2>
    <p>A parent or guardian can contact us about a child?s photograph or personal information. Please do not submit unnecessary information about children through the enquiry form.</p>
    <h2>Changes to this policy</h2>
    <p>Updates will appear on this page with a revised date. Please review it when you have questions about how the website handles information.</p>
    <h2>Contact Rashmi Photography</h2>
    <p>Email: <a href="mailto:contactus@rashmiphotography.com">contactus@rashmiphotography.com</a><br/>Phone: <a href="tel:+919705997571">+91 97059 97571</a></p>
    <p><a href="/cookie-policy/">Cookie Policy</a> ? <a href="/#contact">Contact the studio</a></p>
  </main>
}
