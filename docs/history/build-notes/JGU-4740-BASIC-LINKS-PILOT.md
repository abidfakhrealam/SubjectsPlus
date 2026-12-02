# Build 40: existing Basic guide links pilot

Enable `JGU_QUILL_BASIC_PILOT=1`, `JGU_QUILL_BASIC_RICH_PILOT=1`, and `JGU_QUILL_BASIC_LINKS_PILOT=1` on a backed-up staging server. The record pilot flag is independently optional.

Existing Basic boxes with balanced, attribute-free structural HTML and links written exactly as `<a href="...">` may be offered Quill. Allowed link protocols: `https:`, `http:`, `mailto:`. Protocol-relative, relative, `javascript:`, `data:`, and links with extra attributes are excluded. Tables, images, CSS and unsupported elements remain CKEditor. Original textarea HTML is preserved until user edits. Disable the links flag to roll back on next page load.

**Security and fidelity limits:** This is an eligibility gate, **not an HTML sanitizer**. No database conversion occurs. Quill can normalize HTML after editing; URLs, encoded entities, heading/list structure, and mixed formatting need browser save/reopen tests. Do not deploy to production before tests on a database copy, including link click-through and sanitization of content at output boundaries.
