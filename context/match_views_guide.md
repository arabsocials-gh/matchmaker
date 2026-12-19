# Matchmaker Plugin — Match States and Views

## Match list

The Matches tab starts with all approved, matched, archived, rejected and expired
records in descending `COALESCE(approved_at, created_at), id` order. Each card
shows both members' responses and a status. Pending-review records are not
visible to members.

| Match | List actions |
| --- | --- |
| Approved, within its response window, neither response declined | Details (profile), Check Response (response screen) |
| Both accepted, with approved, matched or archived status | Check Details (profile), Contact Info (contact screen) |
| Declined, expired, or non-mutual archived/matched | No profile or contact action |

An approved non-mutual match whose response deadline has passed appears expired
and cannot be opened, even if the expiration worker has not updated its status.
Archived or matched status by itself never establishes mutual acceptance.
The list does not display contact details.

## Selected match screens

- **Profile (step 2):** Candidate details and, while the member's response is
  pending, accept and decline actions. Mutual profiles link to contact details.
- **Responses (step 3):** Both responses and next steps for an open match.
- **Decline confirmation (step 4):** Requires a reason before submitting.
- **Contact (step 5):** Phone, email and social links are rendered only if both
  stored responses are accepted. This also applies to archived mutual matches.

Each screen can return to the match list. Accepting reloads the same match and
opens its response or contact screen; declining returns to the list. The server
checks match participation and whether the selected record can still be opened.

## Expiry

The response window is configured in **Matchmaker > Settings > General > Match
Review Expiry Duration** (`mm_match_expiry_days`). The deadline is the approval
time plus this duration, falling back to creation or update time where needed.
The expiration worker updates overdue records; list access also checks the
deadline before that worker runs.
