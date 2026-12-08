# Sector Alarm for Jeedom

This community plugin connects one or more Sector Alarm panels to Jeedom. It uses the remote Sector Alarm service to read available status and perform actions allowed by the account. It is not an official Sector Alarm plugin.

## Installation and updates

Install the plugin from the Jeedom Market or an authorized Git source, then enable it in Jeedom. After an update, review each panel’s settings and open the Sector Alarm panel. Updates may add missing standard commands or repair display templates while preserving existing histories and customized names.

## Add a panel

In the Sector Alarm panel, create or select a Jeedom panel equipment and open its settings. Enter the Sector Alarm email address and password for that panel. Credentials are configured separately for each panel equipment.

By default, the PIN is requested for every arming or disarming action. The “No PIN prompt” mode stores an encrypted PIN on the Jeedom instance. Turning this mode off and saving clears the stored PIN. Use this option only when Jeedom access and server security are appropriately restricted.

Run discovery to bind the remote panel and create supported device equipment. If panel-only mode is enabled, the plugin binds the panel without discovering or updating child devices.

## Panels and devices

The panel displays installations, known status and discovered devices. Available commands depend on the data provided by Sector Alarm and the hardware type. They can include full arm, partial arm, disarm and device information.

Some devices do not report a direct connection status. In that case, the panel may show an estimate based on recent observations; this estimate is not a status reported by the device itself.

Jeedom manages command IDs, equipment names and histories. Translating the interface does not replace existing customized names.

## Camera photos

For supported cameras, a command requests a photo. Archived photos are stored locally by the plugin in Jeedom and can be viewed from Desktop and Mobile interfaces. Download and deletion actions are available in the relevant administration views.

Deleting archived photos is permanent. Check the displayed scope before confirming a bulk deletion from panel settings.

## Access and security

Restrict panel settings and administration actions to authorized Jeedom users. Do not share screenshots or logs containing credentials, PINs, tokens or private photos. Alarm commands are sent to the Sector Alarm service and may affect a real installation; verify the selected panel before acting.

Behavior depends on account capabilities and the remote API. A connection error does not mean that the real alarm state has changed.

The plugin is intended to be free on the Market. Supporting its maintenance is optional: [Liberapay — jerome-73](https://liberapay.com/jerome-73/). Donations do not provide benefits or additional access.

## Help and reporting

When reporting a problem, include the plugin and Jeedom versions, the steps taken and the observed message. Remove credentials and private data. See the [security](security.md) and [technical prerequisites](prerequis.md) pages.
