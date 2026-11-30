# App Store fixtures

Recorded on 2026-11-30 from Apple's public endpoints for app 284882215, one request each:

| File                     | Source                                                                                            |
| ------------------------ | ------------------------------------------------------------------------------------------------- |
| `feed-us-page-1.json`    | `https://itunes.apple.com/us/rss/customerreviews/page=1/id=284882215/sortby=mostrecent/json`      |
| `feed-us-page-10.json`   | `https://itunes.apple.com/us/rss/customerreviews/page=10/id=284882215/sortby=mostrecent/json`     |
| `feed-gb-page-1.json`    | `https://itunes.apple.com/gb/rss/customerreviews/page=1/id=284882215/sortby=mostrecent/json`      |
| `feed-no-entries.json`   | `https://itunes.apple.com/us/rss/customerreviews/page=1/id=1/sortby=mostrecent/json` (unknown ID) |
| `feed-single-entry.json` | Derived from `feed-us-page-1.json`: `feed.entry` is its first entry as an object, not an array.   |
| `lookup-us.json`         | `https://itunes.apple.com/lookup?id=284882215&country=us`                                         |
| `lookup-gb.json`         | `https://itunes.apple.com/lookup?id=284882215&country=gb`                                         |
| `lookup-empty.json`      | `https://itunes.apple.com/lookup?id=1&country=us`                                                 |

Page 11 of the feed returns HTTP 400 with the body `CustomerReviews RSS page depth is limited to 10`; tests fake that response inline.

## Anonymisation

- `author.name.label` is replaced with "Reviewer 1", "Reviewer 2", … in order of appearance within each file.
- `author.uri.label` keeps its storefront but its account ID becomes `id0` (`https://itunes.apple.com/us/reviews/id0`).
- `@handles` in review titles and bodies become `@redacted`.

Everything else (review IDs, ratings, dates, versions, text) is as Apple returned it.
