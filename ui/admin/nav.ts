import { MessageSquare } from "lucide-react";
import { registerFeature, registerModule } from "@pageflow/admin";

/**
 * The messaging section in the admin sidebar.
 *
 * Registered as a FEATURE as well as a module, so a school that does not run its
 * internal messages through this system can switch the section off without the
 * nav showing a page that answers 503.
 *
 * The finance chat is NOT in the sidebar: this UI has no finance page (see the
 * plugin's README for what was cut and why).
 */
registerFeature({
  id: "messaging",
  label: "Messagerie",
  description: "Les conversations internes entre la direction, les enseignants et les familles",
});

registerModule({
  id: "messaging",
  sectionLabel: "Messagerie",
  order: 70,
  features: ["messaging"],
  items: [
    {
      id: "messaging",
      label: "Messagerie",
      icon: MessageSquare,
      path: "/messaging/inbox",
      parentPath: "/messaging/inbox",
    },
  ],
});
