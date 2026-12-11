# [Version 1.0.7] - 2026-12-09
* Feature - Christmas & New Year sale notice, running December 14 to January 6.
* Feature - Sale notices are hidden when any ThemeGrill pro product has an active license.
* Feature - Pro products without an active license now get a notice encouraging a license purchase during the sale.
* Enhancement - Redesigned plugin deactivation feedback popup with a close button, full-width selectable options, a "Takes about 10 seconds" note and a "Skip & Deactivate" link.
* Enhancement - Follow-up comments are now optional, except "I have a different reason", which needs at least 10 characters (checked in the popup and on the server).
* Enhancement - Refreshed deactivation popup wording and placeholders.
* Tweak - Sale notices are shown to administrators only.
* Tweak - Sale notice badge now reads "One time offer", and the close button moved to the top right.
* Fix - Sale notice could not be closed on product pages.
* Fix - An unknown or missing sale event no longer falls back to the Black Friday notice.
* Fix - Closing a sale notice now dismisses only that sale's notice.
* Fix - Fatal error on the Plugins page when a product adds a deactivation option that has no label.
* Dev - Sale notice close action renamed to `themegrill_sdk_dismiss_event_notice`. The old Black Friday action still works for existing links.
* Dev - Added unit and end-to-end tests for the deactivation feedback popup.

# [Version 1.0.6] - 2026-11-27
* Tweak - Black Friday notice now runs until December 4 with "Up to 45% OFF".
* Tweak - Closing the Black Friday notice hides it for two days instead of a year.
* Feature - "Don't show again" link hides the Black Friday notice until next year.
* Fix - Black Friday link tracked under last year's campaign name.

# [Version 1.0.5] - 2026-11-23
* Fix - Missing ThemeGrill logo in the Black Friday notice.
* Tweak - Black Friday notice text changed to "Up to 50% OFF everything!".
* Fix - Invalid survey asset URL on Windows when the theme's SDK copy is used.

# [Version 1.0.0] - 2025-11-12
* Initial release
