# UI direction

User decisions D-01–D-07: a cleaner application interface with similar TROPHY coloring; mentors ranked by most requests and opportunities by most clicks using initial mock data; English first, Serbian deferred; homepage presents both discovery sections. Reference: https://trophy.fon.bg.ac.rs/ and `.planning/intel/sources/ui-reference.md`. Reference HTML/CSS declarations were observed, not an exact rendered clone.

Implemented tokens: magenta #C3317D, slate #2F3742, contrast-adjusted magenta text #A52667, secondary text #59616C, light surface #FAF9FB and border #E5E4E8. System sans-serif typography avoids runtime font requests. Max content width 1180px; responsive navigation switches below 800px, cards become single-column below 620px. Proposed typography/spacing are implementation choices, not additional user decisions. White text on the magenta button and dark text on white support normal-text contrast; visible focus, skip link, semantic headings and labelled navigation support keyboard access.

The initial avatar initials deliberately depict fictional fixtures without implying real mentor identities. Local/testing fixtures carry an explicit sample note. Request/click counts are internal sort values, never fake measured badges. Stable ascending numeric fixture IDs break ties. HomepagePreview projects allowlisted public fields before views receive data. Production ignores sample configuration and renders empty states; future repositories must preserve consent/publication rules. Fixtures use no personal contacts or visitor tracking.

Header has Home/Mentors/Opportunities and Log in/Join entries. Livewire toggle exposes expanded state and controlled navigation; Escape closes the mobile menu and returns focus to the toggle. Preview destinations honestly explain upcoming availability. Cards represent samples without pretending detail pages exist. No phase jargon or backend implementation details appear in the product flow.

No UI-SPEC certification is claimed. Browser evidence and remaining human aesthetic review are recorded in the plan summary. Future directories/profile/account screens follow `wireframes.md`.
