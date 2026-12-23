# Design system

Defined in `frontend/app/globals.css` and `frontend/components`.

**Idea:** the 田字格, the squared practice paper every Chinese learner writes on. It frames characters across the site, and nothing else is decorative.

| Token | Light | Dark | Use |
|---|---|---|---|
| `brand` | `#006A4E` | `#4CC79D` | actions, progress |
| `seal` | `#C8321F` | `#FF8A78` | logo, errors |
| `ink`, `muted` | `#13211B`, `#55665E` | `#E6EEEA`, `#9DB0A7` | text |
| `bg`, `surface`, `line` | `#F5F8F6`, `#FFFFFF`, `#D3DDD8` | `#0D1512`, `#15201B`, `#2C3D35` | areas |
| `gold` | `#FDF1D3` | `#3A2F12` | notices, locked and unreviewed items |

**Tone colours** always mean a Mandarin tone: first red, second amber, third green, fourth blue, neutral grey. The tone mark is always there too, so colour is never the only sign.

**Type:** Anek Bangla for headings (Bengali and Latin from one family), Noto Sans and Noto Sans Bengali for text, Noto Sans SC for Chinese. All fonts are served from the site itself.

**Components:** `ui.tsx` has Button, LinkButton, Badge, Input, Area, Select, Check, Modal, Toast, Progress, Loading, Empty, ErrorBox, Locked, Pager, Table, PageHead. `zh.tsx` has Pinyin, Speak, Meaning, StrokePad, ReviewNote. `question.tsx` has every answer type.

**Rules**

- Touch targets are 44 px where possible, and visible focus is never removed.
- Interface text lives in `messages/*.json`, never in components.
- Synthetic audio, unreviewed text and practice tests are always labelled as such.
- Motion stops when the visitor asks for less of it.
