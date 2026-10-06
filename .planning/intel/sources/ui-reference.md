# TROPHY UI reference evidence

Observed: 2026-10-06. Authority: user's UI-reference instruction. Inspection: extracted page content and fetched HTML/CSS; no rendered browser screenshot was inspected. CSS defaults and widget overrides can differ, so tokens below are observed declarations, not a finalized design contract.

## Reference pages
- https://trophy.fon.bg.ac.rs/ — project overview, numbered sections, image-backed sections, repeated site navigation, contact/footer.
- https://trophy.fon.bg.ac.rs/about-us/ — sectioned project introduction and methodology.
- https://trophy.fon.bg.ac.rs/participants-3/ — partner listing with logos and links to detailed profiles.
- https://trophy.fon.bg.ac.rs/fon/ — partner detail page with introduction and project role.
- https://trophy.fon.bg.ac.rs/news/ — dated article summaries linking to details.
- https://trophy.fon.bg.ac.rs/project-outcomes/ — numbered outcomes with approach, KPI and activity sections.
- Contact navigation resolves to homepage contact content.
- Work Packages actual linked route /work-packages-2/ and /results/ returned 503 through browsing; selected news detail returned cache miss. These pages were not successfully inspected. Alternate /work-packages/ also failed.

## Stylesheet evidence
- source: https://trophy.fon.bg.ac.rs/wp-content/uploads/elementor/css/post-13.css
- Elementor global primary #C3317D (magenta), secondary #2F3742 (slate), text #7A7A7A, accent #61CE70.
- Global font declarations: Roboto for primary/text/accent, Roboto Slab for secondary. These are defaults, not proof of every widget's rendered font.
- Desktop container max width 1140px; global media rules at 1024px and 767px; widget gaps 20px.
- source: https://trophy.fon.bg.ac.rs/wp-content/uploads/elementor/css/post-6.css
- Homepage widget overrides include Roboto and Verdana; explicit slate #2F3742, white #FFFFFF and translucent #1E2A397A; photo backgrounds and gradients.
- source: https://trophy.fon.bg.ac.rs/ (fetched HTML)
- Astra theme declarations include Titillium Web and palette magenta #C3317D, darker #8B2159, pink #FF4DA6/#FF69B4, neutral surfaces. Individual declarations require rendered verification before choosing component styles.

## Application interpretation
- source: User instruction; TROPHY_Networking_Platform_Product_Summary_v1.1.pdf §§3, 6, 8
- Design inference for later wireframes: carry brand colors and typography into public directory/profile/opportunity pages; use partner listing/detail and news listing/detail as structural references for cards and content pages.
- Application navigation must serve mentor discovery, opportunities and account workflows from the PDF. Existing project-site menu, WordPress/Astra/Elementor implementation, project KPIs, booking plugin and embedded third-party images do not create MVP requirements.
- Confirm contrast and keyboard behavior when building the application. No UI-SPEC, final wireframes or exact visual-match claim is made by this ingest.
