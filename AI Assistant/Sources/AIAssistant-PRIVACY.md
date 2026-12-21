# AI Assistant for SMF 2.1: Privacy and Transparency

Applies to: AI Assistant 1.3.0
Author: BoredSkull (https://boredskull.net)
Last updated: 20 December 2026

This file explains what AI Assistant sends to an AI service, when it sends it, what it keeps on your forum, and what you can switch off. Administrators can read it on the forum at Admin > Configuration > AI Assistant > Privacy guide, next to a summary of the forum's current settings.

## The short version

- Nothing is sent to any AI service until an administrator sets one up.
- The forum administrator chooses the AI service. BoredSkull does not run one and does not receive your data.
- Writing tools, topic summaries and AI reviews only run when someone clicks a button.
- Auto-screening is the one feature that runs by itself. It is off by default.
- The mod does not add email addresses, IP addresses, passwords or member IDs to what it sends.
- Display names are sent with posts when a topic is summarised or a reply is drafted.
- If the forum uses an outside AI service, post text leaves the forum's server. To avoid that, use a self-hosted model.
- The note under the assistant links members to the forum's own privacy policy, once the administrator has written one.

## Where the data goes

1. A member clicks an AI button, or auto-screening checks a new post.
2. The forum's server sends the text to the AI service chosen by the administrator.
3. The AI service sends its answer back to the forum's server.
4. The forum shows the answer.

The member's browser never contacts the AI service directly, so the service sees the forum server's IP address, not the member's.

The administrator can use a different AI service for each task, and can let members choose between the ones that are set up. Only the service used for a request receives that request's text.

## What is sent

| Feature | When it runs | What is sent |
|---|---|---|
| Proofread, improve, shorten, expand, change tone, translate, suggest titles | A member clicks it | The text in the editor, including any quotes in it, plus the chosen tone or language |
| Custom instruction | A member clicks it | The text in the editor and the member's instruction (up to 300 characters) |
| Draft a reply | A member clicks it | The topic title, the opening post, recent replies (15 posts by default), each poster's display name and post date, and the member's own notes |
| Topic summary | A member clicks it and no current summary is saved | The topic title, number of posts, the opening post, recent replies (40 posts by default), and each poster's display name and post date |
| AI review | A moderator clicks it | The post's subject and text, and the forum's community rules. The author's name is not added |
| Auto-screening (off by default) | A guest or new member submits a new post | The post's subject and text, and the forum's community rules. The author's name is not added |
| Test connection, Fetch models | An administrator clicks it | The API key, and a short test message for the connection test. No member content |

When a topic is read for a summary or a drafted reply, quotes of other posts are left out and each post is cut to 2,000 characters. Summaries are put through the forum's word censor.

Every request also includes the API key for that service and the written instructions (prompt) for the task. Some prompts include the forum's name. OpenRouter is also sent the forum's name and web address.

Default size limits, which the administrator can change:

- Editor text: 8,000 characters
- Topic text: 12,000 characters in total

## What is not added

The mod does not add any of these to a request:

- Email addresses, IP addresses, passwords or member IDs
- Profile details, signatures or avatars
- Attachments
- Personal messages a member has received
- Posts awaiting approval, or posts in boards the member cannot see, when it reads a topic

**Important:** if someone types personal details into a post or the editor, those details are part of the text and will be sent with it. The mod does not detect or remove them.

## Personal messages

The writing tools are off in personal messages by default. If an administrator turns them on, only the text in the member's editor is sent, and only when they click a tool. If that text quotes a message they received, the quote is sent too.

## What is stored on the forum

| Stored | What it contains | How long |
|---|---|---|
| Usage log | Member ID, time, task, AI service, model, token counts, result, related topic or post ID, and a short note | 90 days by default, removed by SMF's daily maintenance. The administrator can change this; 0 keeps it forever |
| Topic summaries | The summary, the AI service and model, who requested it, and when | Until replaced, cleared by an administrator, or removed on uninstall |
| API keys | Encrypted with AES-256-GCM | Until changed or removed |

- The usage log does not store the text sent or the AI's full answer.
- The short note can hold an error message. For auto-screening it holds the verdict and the AI's reason, which may describe the post.
- If a topic changes, its old summary is no longer shown and a new one is made on request.
- Uninstalling with "Remove all data" ticked deletes the log, summaries, settings, keys and permissions.
- Nothing here deletes copies held by the AI service. Those follow that service's own policy.

Other mods in the BoredSkull ecosystem can be told that an AI request, summary, review or held post happened. Those notices contain no member text, prompts or API keys.

## How AI affects posts and members

- **Writing tools** show a preview. Nothing changes until the member chooses to use it.
- **Summaries** are labelled as AI-generated, with a reminder that they can be wrong.
- **AI review** only advises. It takes no action on the post or the member.
- **Auto-screening** can hold a new post for approval. A moderator makes the final decision. It does not delete posts, ban members or give warnings.
- Auto-screening does not check edits. If the AI service fails or gives an unclear answer, the post goes through as normal.

AI can be wrong or biased. Moderators should read the post itself before acting.

## AI service policies

Each service has its own rules on keeping data and using it for training. They depend on your account and plan, and they change. Check the current policy before you switch a service on.

| Service | Policy | Points to check |
|---|---|---|
| OpenAI | https://developers.openai.com/api/docs/guides/your-data | Retention of abuse-monitoring logs; data sharing settings |
| Anthropic (Claude) | https://privacy.claude.com/en/articles/7996866 | Retention period and its exceptions |
| Google Gemini | https://ai.google.dev/gemini-api/terms | Free use can differ from paid use on training and human review; UK/EEA rules; age restrictions |
| Mistral | https://docs.mistral.ai/admin/monitor-comply/privacy-data-controls | Training opt-out, especially on free plans |
| GroqCloud | https://console.groq.com/docs/your-data | Retention and zero data retention settings |
| OpenRouter | https://openrouter.ai/docs/guides/privacy/provider-logging | It passes requests to other companies, each with its own policy |
| Custom server | The policy of whoever runs it | A model on your own server keeps the text under your control |

## Administrator checklist

- [ ] Read the current policy of every AI service you enable.
- [ ] Turn off training on your data if the service offers that choice.
- [ ] Check the service's age rules if under-18s may use your forum.
- [ ] Exclude private, staff and sensitive boards.
- [ ] Leave personal message support off unless you need it.
- [ ] Keep "Show a short privacy note under the assistant" on.
- [ ] Write a privacy policy (Admin > Members > Registration > Privacy Policy) so the note can link to it.
- [ ] Set a sensible usage log period.
- [ ] Tell members before turning on auto-screening.
- [ ] Add the notice below to your privacy policy.

You run the forum, so you are responsible for how its data is used, including under laws such as UK GDPR. This file describes how the mod works. It is not legal advice.

## Notice for your members

Copy this into your privacy policy. Replace the parts in [brackets] and delete any line that does not apply.

> **AI features on this forum**
>
> This forum uses AI Assistant to help with writing, topic summaries and moderation. The AI service we use is [SERVICE NAME]. Its privacy policy is at [LINK].
>
> When you use an AI writing tool, the text in your editor is sent to this service. When someone requests a topic summary or a drafted reply, posts from that topic are sent with the display names of the people who wrote them.
>
> Moderators may use AI to check a post against our rules. The AI only advises them.
>
> [Posts from guests and new members are checked automatically by AI and may be held until a moderator reviews them.]
>
> The mod does not add your email address, IP address or password to these requests. Please do not put private information in text you send to the AI tools.
>
> We keep a log of AI use, without the text that was sent, for [90] days. AI is not used in these boards: [BOARD NAMES].
>
> Questions, or want a person to look at a decision again? Contact [CONTACT].

## Questions

Support for the mod: https://boredskull.net

Questions about how a particular forum uses AI should go to that forum's administrator.
