# [VersoBit] Responsive Slider

A lightweight responsive slider for XenForo forums, with public slide management, responsive image variants, widget rendering, and a small dependency-free runtime.

## Requirements

- PHP 7.2.0+
- XenForo 2.1.8+

## What it does

- Adds a `[VersoBit] Responsive Slider` widget, installed by default at `forum_overview_top`.
- Renders active multi-slide banners through a small dependency-free slider runtime with cacheable initialization, semantic controls, reduced-motion handling, and touch swipe support.
- Displays a single slide without loading the slider JavaScript.
- Supports slide titles, image alt text, link URLs, new-window links, display ordering, and active/disabled state.
- Preserves each uploaded source image while its slide remains in rotation, using randomized filenames under `data://pub-data/slider`.
- Accepts genuine GIF, JPEG, PNG, WebP, and AVIF source uploads when the configured image stack can decode them.
- Generates responsive JPEG, WebP, and AVIF variants at up to 640, 960, 1280, 1920, 2560, and 3200 pixels wide without upscaling.
- Serves AVIF first, WebP second, and JPEG last through browser-native `<picture>` selection. The default perceptual-quality targets are AVIF 80, WebP 88, and JPEG 85 with 4:4:4 chroma.
- Provides a public management page at `tools/responsive-slider` for admins and users with the `Manage responsive slider` permission.
- Allows optional custom HTML/CSS injection through `vbResponsiveSlider_extra` and `vbResponsiveSlider_extra.less`.

## Options

#### [VersoBit] Responsive Slider

| Name | Description |
|---|---|
| Enable Responsive Slider | Toggles display of the slider widget. |
| Automatic Rotation | Enables automatic slide rotation. |
| Pause automatic transitions on hover. | Pauses automatic transitions while the cursor is over the slider. |
| Animation Speed | Transition speed in milliseconds. |
| Transition Delay | Delay in milliseconds before moving to the next slide. Automatic rotation must be enabled. |
| Randomize Slides | Randomizes slide order on render. |
| Slider Height Calculation | Chooses fixed height or an average based on active slide image dimensions. |
| Fixed Slider Height | Pixel height used by fixed mode and as the average-mode fallback. |
| Enable Custom HTML/CSS Injection | Includes the extra slider HTML and LESS templates inside the slider frame. |

## Style properties

#### [VersoBit] Responsive Slider

| Name | Description |
|---|---|
| Slider Width | Controls the slider container width. |
| Slide Height | Controls the configured desktop slide height. |
| Border Radius | Controls the slider image/container border radius. |
| Container Box Shadow | Controls the slider container shadow. |
| Slider Container Margin Bottom | Controls spacing below the slider. |
| Float Position | Controls the default float position. |

## Slide management

Admins can manage slides automatically. Non-admin users need the `Manage responsive slider` general permission.

Manage slides from:

```text
tools/responsive-slider
```

Each slide requires a genuine GIF, JPEG, PNG, WebP, or AVIF upload before it can be saved. If image alt text is left blank, the slide title is used as the fallback alt text.

Modern variants are generated when the server image stack supports their encoders. JPEG is always required as the compatibility fallback. Existing images keep working after upgrade; upload a replacement to compile the preserved original and multi-format variant set.

The same page includes slider height controls. Fixed mode uses the configured pixel height. Average mode calculates the slider aspect ratio from active slide image dimensions and falls back to the fixed height when no active dimensions are available.

## Installation

Upload the contents of the release zip's `upload/` directory to the XenForo installation root, then install or upgrade `[VersoBit] Responsive Slider` from the XenForo Admin control panel.

After installation, enable the slider option and add slides from the responsive slider management page.

## Development

This is the development package repo for:

```text
/src/addons/VersoBit/ResponsiveSlider
```

Build output includes bundled JavaScript from `_files/js/VersoBit/` as configured by `build.json`. The slider runtime is kept small and ships as `vbResponsiveSlider.min.js`.

## Uninstall behavior

Uninstall removes the `xf_vb_responsive_slider_slide` table and the `vbResponsiveSlider` widget. Uploaded slide image files under `data://pub-data/slider` should be removed manually if they are no longer needed.
