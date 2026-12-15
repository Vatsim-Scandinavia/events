# A bot token, called from the Hub, for Clearing Roster Channels

Roster Channels are ordinary text channels where controllers also coordinate, and once an Occurrence has ended the channel should show only its pinned messages and the Roster Message. A webhook can only touch the messages it posted itself, so it can't read the channel or remove what people wrote. We therefore give the Discord Integration one Hub-wide bot token, used only for Clearing, and call Discord's REST API with it from the Hub's own queued jobs. There is no standalone bot process to host, and Roster Messages are still posted and edited through each Event's webhook.

## Considered Options

- **Webhooks only**: can't clear messages people wrote.
- **A forum channel with one post per Occurrence**, created through the webhook: needs no bot, but the vACC wants to keep a single text channel per Event.
- **A standalone Discord bot**, as the vACC ran before: one more service to host and keep in step with the Hub, and one more place for the code to live.

## Consequences

- The Discord Integration is no longer webhook-only. The bot token is a secret that can delete messages in every channel the bot can see, so it's encrypted at rest and only ever used for Clearing.
- Clearing is its own Integration Feature, off by default, and only works while Roster Messages are on. Without a bot token, Roster Messages work as before.
- A Roster Channel belongs to exactly one Event, or Clearing after one Event's date would delete another Event's coordination.
- Discord only bulk-deletes messages under 14 days old, so older messages are deleted one at a time, within Discord's rate limits.
