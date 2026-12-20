# Styles and the illustrated home header

People choose how the Hub looks and feels in **Appearance** (the palette button in the top bar): Liquid Glass, Modern clean,
Minimal, Cartoon or Pastel, each in light and dark. The company sets the default in its pack (`branding.style`); the company's
accent colour and logo stay in every style.

## The illustrated header

Two styles greet you on the home page with a picture instead of a plain heading:

* **Pastel:** a dusk-hills landscape with a sun or moon, drifting clouds, a balloon, pines, a little house and a meadow.
* **Cartoon:** an anime city skyline with a sun that sends out speed lines (or a moon and sparkles), cel-shaded clouds, a train
  on a viaduct, windows that light up after dark, cherry-blossom petals and a paper plane.

Both come in four scenes (morning, afternoon, evening, night), each in the light and the dark theme, and everything in them is
drawn from variables, so the scenes cross-fade when they change. The words sit on a veil that keeps them readable (contrast
at least 4.5:1 in every scene, theme and screen size; checked in the browser).

### Which scene, and when

By default the picture **follows the sun**: night between the end and the start of civil twilight, morning until solar noon,
afternoon until an hour and a half before sunset, then evening. So in Athens it turns to evening at about 15:40 in December and
at about 19:20 in June. The greeting ("Good morning, Maria") follows the clock instead, so it still says what people expect.

Beside the four scenes in the corner of the header there is a fifth button, **Follow the sun**. Pick a scene instead and the Hub
**remembers it for you** (on your account, so on every device; visitors keep it for the session). Pressing *Follow the sun* goes
back to automatic. An open page re-checks every five minutes.

### Where the company is

The sun is worked out for the place of the company's timezone (Europe/Athens is Athens). To be exact, give the coordinates in
`pack.yaml`:

```yaml
location: { latitude: 40.64, longitude: 22.94 }   # Thessaloniki
```

Where the sun does not rise or set (polar summer or winter) the picture falls back to the clock.

## For developers

* The scenes are the partials `resources/views/partials/dusk-hills.blade.php` and `skyline.blade.php`; their colours are
  the variables in the "Pastel header" and "Cartoon header" sections of `resources/css/styles.css`.
* `App\Support\SunScene` works out the part of the day (`part()` by the sun, `clockPart()` by the clock).
* The choice is the user preference `home.scene` (`auto` is stored as nothing).
