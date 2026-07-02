# AssetFlow — GLPI Asset Action Forms

![GLPI](https://img.shields.io/badge/GLPI-11.x-1a7fbb)
![PHP](https://img.shields.io/badge/PHP-8.2%2B-777bb4)
![License](https://img.shields.io/badge/License-MIT-green)

**AssetFlow** is a form builder for asset workflows in **GLPI 11**. Design your own action forms — *handover*, *return*, *damage*, *departmental handover*, *delivery*, … — that let an operator, in one click:

1. pick the target asset(s),
2. fill in a few fields, and
3. have the form **automatically update the asset's data** (status, user, location, group, …)

…and, optionally, **generate a PDF protocol** (via the companion Protocols plugin). Every run is recorded for audit.

---

## Features

- **Single-screen builder** (styled like GLPI's rule editor): form header + **selection fields** + **actions** + **protocol-only fields**, edited inline and saved in one go.
- **Selection (target) fields** — one field can combine **several item types** (e.g. Computer + Monitor + Phone), searched through a single unified picker; you can also pick User, Group, Location, Manufacturer, Supplier, State, Budget, Contract, Entity, and custom assets.
- **Actions** — set any asset column (status, user, location, serial/inventory number, comment, …) plus the virtual **Group** and **Responsible group** relations (which GLPI 11 stores outside the asset row). Each action's value can be: *operator-picked*, a *fixed value*, or taken *from a variable*.
- **Variables** — capture a picked value once and reuse it across multiple actions (e.g. choose a department once, write it to both group fields).
- **Conditions** — run an action only when a variable is *filled* or *empty*, so a single form can handle both a per-person and a per-department handover.
- **Protocol-only fields** — collect data (damage description, contact phone, …) that goes **only onto the document**, never written to the asset.
- **Optional PDF protocol generation** — hands off to the Protocols plugin after the changes are applied, auto-resolving the recipient, the group, and (for returns) the previous handover protocol number.
- **Run log (audit)** — records who ran which form, when, on what assets, what changed and which protocols were produced; also stamps the asset's native GLPI history.
- **Multiple assets at once**, entity-restricted, and custom-asset aware.
- **Theme-safe UI** — adapts to GLPI's light / dark / colored themes.

## Requirements

| Component | Version |
| --------- | ------- |
| GLPI      | 11.0 – 12.0 (the 11.x series) |
| PHP       | 8.2 or newer |

**Optional integrations**

- **Protocols** plugin (internal slug `protokoly`) — required only for PDF protocol generation.
- **Chronos** plugin — lets you browse each asset's/user's change history (including AssetFlow runs) as a timeline.

## Installation

1. Copy this project into your GLPI `plugins/` directory. **The folder must be named `assetflow`:**
   ```
   glpi/plugins/assetflow/
   ```
2. In GLPI, open **Setup → Plugins**.
3. Find **AssetFlow**, click **Install**, then **Enable**.

## Usage

**Build a form** — go to **Tools → AssetFlow → Manage forms → New**, then open the **builder**:

1. **Header** — name, icon, color, and (optionally) protocol generation + template.
2. **Selection fields** — what the operator picks (assets, user, group, …). Use the advanced (⋯) options to name a *variable*, mark a User field as the protocol recipient, expose a protocol token, or add help text.
3. **Actions** — what the form writes to the asset (status, user, location, group, …), each in *operator-picks* / *fixed* / *from-variable* mode, optionally gated by a condition.
4. **Protocol-only fields** — data collected for the document only.

**Run a form** — from **Tools → AssetFlow**, click a form, pick the asset(s), fill the fields, and confirm. A result page summarises what changed and previews any generated protocol.

## Permissions

Managed per profile under **Administration → Profiles → AssetFlow**:

| Right                     | Description                                                             |
| ------------------------- | ----------------------------------------------------------------------- |
| `plugin_assetflow_form`   | Manage forms — read / create / update / delete / purge.                 |
| `plugin_assetflow_run`    | Run forms on assets — read and execute.                                 |

Applying changes still requires the operator to have GLPI's own update permission on each asset.

## Settings

Under **Tools → AssetFlow → Settings** you can toggle the **Protocols integration** on or off. The plugin stores its settings via GLPI's core config store (context `plugin:assetflow`).

## Uninstall

Uninstalling from **Setup → Plugins** drops the plugin's tables, removes its profile rights, display preferences and settings.

## Documentation & language

The user interface currently ships with Polish labels. A detailed step-by-step user manual (in Polish) is available in [`INSTRUKCJA.md`](INSTRUKCJA.md); this README is the English reference.

## License

Released under the [MIT License](LICENSE).

## Author

Created and maintained by **[Marak123](https://github.com/Marak123)**.
Developed with the assistance of **Claude Code (Opus 4.8)**.
