# Промпты для сферы Orby

Все генерации — Qwen-Image 2.1 через ComfyUI (i2i, `TextEncodeQwenImage21`), 25 шагов,
CFG 1, euler/simple. Быстрый подбор — `resolution=512` и несколько сидов; финал — тот же
сид на 1024/2048. Прозрачность — обязательная обёртка в начале промпта.

## 1. «Живая сфера» с глазами (рабочий, выбран 12.12.2026)

Референс: `emotions/question.png`. Генерирует глаза на сфере, сохраняя панель и кольцо.
Именно этот текст дал варианты 4101/4107/4121/4161.

```
This is an RGBA format image with transparency. Keep everything from <image1> unchanged: the glossy black
metal sphere, its thin gold ring, the floating amber translucent panel with hairline circuit traces, the
golden question mark, and the fully transparent background.
ONE change: bring the sphere to life by adding a face. Two large expressive eyes sit symmetrically on the
front of the sphere, in its upper third: soft warm glowing amber-white light with dark round pupils and a
small bright catchlight. The eyes must look like light coming from inside the metal, integrated into the
surface — not stickers, not painted decals, no mouth, no eyebrows drawn on.
Expression: friendly, curious, slightly puzzled — an innocent look that matches the question mark on the
panel. Keep the sphere's smooth continuous gradient and metal reflections; the eyes glow softly onto the
surrounding metal. Do not add arms, legs or other body parts. Background remains fully transparent.
The image has an alpha channel and a transparent background.
```

## 2. Материал сферы: как добивались чистого металла

Что НЕ работает: «brushed metal» — модель рисует продольные борозды и тёмное пятно снизу.
Что работает (получено в сидах 3113/3213/3313):

```
The sphere must be ONE single seamless object made of ONE uniform material — polished black chrome —
with a smooth continuous gradient from the bright specular highlight in the upper left, across the equator,
all the way to a deep dark lower half that fades softly into shadow.
There must be NO horizontal seam, NO equator line, NO band, NO second material at the bottom,
NO grey block, NO bounce light from below. The transition from lit to unlit must be perfectly gradual.
```

## 3. Наклон кольца

Текстом модель путает «left higher». Работает связка: референс иконки + явная формулировка.

```
Ring orientation must follow <image2>: the ring's LEFT end is raised and points up-left,
the RIGHT end dips down-right.
```

## 4. Ограничения композиции (проверенные)

```
The panel is smaller than the sphere, fully inside the frame,
with the glyph about one third of the panel height.
Sphere fills about 85% of the frame height.
The panel floats at the right third and overlaps the sphere only slightly.
```

## 5. Pixar-стиль (эксперимент 12.12.2026)

Стилизация под 3D-анимацию: крупные глаза, мягкий свет, «плёночная» подача.

```
This is an RGBA format image with transparency. Pixar-style 3D animated character render:
a friendly glossy black metal sphere character with two big expressive cartoon eyes — oversized irises,
large dark pupils, bright catchlights — sitting in the upper half of the sphere. The eyes glow warmly
and feel like light from inside the metal, not stickers.
A thick double-layered brushed gold ring orbits the sphere, clearly tilted: left end raised, right end
dipping. A small translucent amber glass panel with hairline circuit traces floats at the right side,
showing one glowing golden question mark.
Soft cinematic studio lighting, strong key light from upper left, cool rim light, gentle subsurface-soft
shading, smooth gradients, high-end animation feature film look, clean silhouette, appealing character
design. No mouth, no arms, no legs, no extra body parts. Background fully transparent.
The image has an alpha channel and a transparent background.
```

## Как повторять

```bash
# быстрый подбор: 6 сидов по 512
python3 tools/orb-gen.py --mode nobg ...      # см. tools/ для текущих графов
# финал: тот же сид и промпт, resolution 1024 / 2048
```

## 6. Эмоции: меняем ТОЛЬКО глаза (12.12.2026, 512, 11–14 с на кадр)

Референс фиксирован: `emotions/q-pixar-s5131.png`. Шар, кольцо и панель не трогаем —
меняется только выражение. Именно эта формулировка дала шесть чистых эмоций.

```
This is an RGBA format image with transparency. Pixar-style 3D animated character.
Keep the sphere, the gold ring and the floating amber panel with the question mark EXACTLY as in <image1>:
same material, same reflections, same lighting, same positions, same transparent background.
Change ONLY the eyes and the expression around them. The new eyes: {eyes}
No mouth, no eyebrows drawn on, no arms, no legs, no extra body parts. Background fully transparent.
The image has an alpha channel and a transparent background.
```

Подстановки `{eyes}` и сиды:

| Эмоция | `{eyes}` | Сид | Файл |
|---|---|---|---|
| радость | very happy, eyes squeezed into bright upward arcs like smiling crescents, warm golden glow, tiny sparkles | 5207 | `emo-joy.png` |
| удивление | wide open round eyes, huge pupils, irises bright white-blue, small highlights, startled but friendly | 5214 | `emo-surprise.png` |
| грусть | big round eyes looking slightly down, glossy and teary, drooping upper lids, soft blue glow | 5221 | `emo-sad.png` |
| злость | narrowed sharp eyes, tilted inward, intense red-orange glow, focused and a bit grumpy | 5228 | `emo-angry.png` |
| подмигивание | one eye open and cheerful, the other squeezed shut in a playful wink, warm amber glow | 5235 | `emo-wink.png` |
| сон | half-closed heavy eyelids, soft dim glow, relaxed and calm, one tiny light spark | 5242 | `emo-sleepy.png` |

## 7. Реакция на вопрос + единый цвет глаз (12.12.2026)

Два референса: `<image1>` = `emotions/q-pixar-s5131.png` (тело, кольцо, панель),
`<image2>` = `emotions/q-eyes-s4101.png` (эталон цвета и формы глаз).

```
This is an RGBA format image with transparency. Pixar-style 3D animated character.
Keep from <image1>: the black metal sphere, the gold ring, the floating amber panel with the question mark,
the material, reflections, lighting and positions — all unchanged.
Keep the EYE STYLE from <image2>: soft warm amber-white glow with dark round pupils and a small bright
catchlight, light coming from inside the metal, not painted on.
IMPORTANT: both eyes must be exactly the SAME colour — one warm amber-white tone, no blue irises,
no red or orange glow, no heterochromia, no coloured contact lenses.
The expression must be an emotional REACTION TO THE QUESTION that appears on the panel — the character is
responding to the question mark, not expressing a generic mood. Expression: {emo}
No mouth, no eyebrows drawn on, no arms, no legs. Background fully transparent.
The image has an alpha channel and a transparent background.
```

| Реакция | `{emo}` | Сид | Файл |
|---|---|---|---|
| озадачен | genuinely puzzled: both eyes slightly narrowed and looking toward the panel, one eyelid a touch lower | 5313 | `react-puzzled.png` |
| любопытен | curious and leaning in: eyes wide open and focused on the question mark, bright, attentive | 5326 | `react-curious.png` |
| задумался | thinking hard: eyes looking up and to the side, slightly squinting | 5339 | `react-thinking.png` |
| удивлён | startled by the question: both eyes very wide, pupils small, a spark of surprise | 5352 | `react-surprised.png` |
| озарило | sudden realisation: eyes bright and round with the inner glow flaring, a happy spark | 5365 | `react-aha.png` |
| сомневается | sceptical: the upper eyelids lowered evenly, gaze flat and unconvinced | 5378 | `react-doubt.png` |

Замечание по результату: «озадачен», «задумался», «сомневается» различаются явно;
«любопытен», «удивлён», «озарило» получились близкими — их надо разводить сильнее.

## 8. Четыре состояния через анатомию глаз (12.12.2026)

Основано на принципах анимации (CLIP Studio Tips, easydrawingtips, FACS): эмоция читается через
**раскрытие века, размер зрачка, направление взгляда и натяжение нижнего века**, а не через
«настроение» словами.

Референсы: `<image1>` = `emotions/q-pixar-s5131.png` (тело), `<image2>` = `emotions/q-eyes-s4101.png` (глаза).

```
...Animate the eyes using the classic animation cues — eyelid aperture, pupil size, gaze direction and
lower-lid tension. The character is reacting to the question on the panel. Expression: {e}.
```

| Состояние | `{e}` | Сиды |
|---|---|---|
| Вопрос | PUZZLED, ASKING — upper eyelids lifted, top of each iris covered, pupils normal, eyes shifted up-right toward the panel, irises slightly closer together, left lid a touch heavier | 6101, 6131 |
| Ошибка | ALARMED — eyes snapped wide, band of sclera above the iris, pupils shrunk to small dots, lower lids tightened and pulled up at inner corners (wince), gaze flicking down-side | 6201, 6231 |
| Успех | SUCCESS — eyes squeezed into upward crescents, lower lids pushed up covering lower half of iris, upper lids lowered, glow brightens, tiny sparkles at outer corners | 6301, 6331 |
| Контроль | CONTROL — eyes narrowed evenly, both lids tight, only middle band of iris shows, pupils slightly dilated, straight level gaze, symmetric, no sclera above iris | 6401, 6431 |

Наблюдение: успех, контроль и вопрос читаются однозначно; **ошибка** выходит ближе к «подозрению» —
нужны ещё меньше зрачки и больше белка над радужкой.
Общая проблема: панель закрывает правый глаз, выражение слабеет. Панель стоит отодвинуть.

## 9. Успех: янтарная панель + зелёный чек-поинт внутри (12.12.2026)

Ключевая формулировка: **панель не перекрашивать**, зелёный приходит только от значка.

```
...Keep unchanged: the sphere, the gold ring, the transparent background and the exact colour of the
floating glass panel — the panel stays the SAME warm amber/cream glass as in <image1>, do not recolour
the panel itself.
On the panel, replace the question mark with a bright GREEN circular badge containing a crisp white
check mark (a checkpoint tick). The badge glows green and that green light spills into the glass around
it, so the green tint comes only from the badge — a soft green halo inside the panel, fading to the
original amber at the panel edges. No glowing outline around the panel, no sticker border.
The eyes must express SUCCESS and JOY, drawn the way animators do a genuine smile: the lower eyelids
pushed UP so they cover the bottom half of each iris, the upper eyelids slightly lowered, and the eyes
curving into upward crescents; small crow's-feet creases at the outer corners, the inner glow brighter
and two tiny sparkles. Both eyes keep the same warm amber-white colour.
```

Сиды: 9101, 9111, 9121, 9131, 9141, 9151. Файлы `ok2-s<seed>.png` в `emotions/`.

Справка по радости в глазах (анимация): глаза-полумесяцы, нижнее веко поднято и закрывает низ радужки,
верхнее опущено, морщинки у внешних углов, искорка. Источники: animeartacademy, animationmentor
(Kevin Koch), easydrawingtips, CLIP Studio Tips.

## 10. ПРИНЦИП: эмоции без нарисованных век (12.12.2026, правило владельца)

Глаза Orby — **два простых светящихся круга с тёмным зрачком**. Никаких век, ресниц, бровей,
дуг, уголков и контуров вокруг глаз не рисуем. Эмоция задаётся только тремя вещами:

1. **форма** светящегося круга (круглый / крупнее / меньше / чуть овальный);
2. **направление** зрачка (прямо в зрителя / в сторону панели / вверх / вниз);
3. **размер** зрачка (широкий / узкий / точка).

Формулировка в промпте:

```
The eyes are SIMPLE GLOWING SHAPES — two soft round orbs of warm amber-white light with a dark round pupil
inside. Do NOT draw eyelids, eyelashes, brows, outlines, arcs, corners or any other anatomy around the eyes.
Convey the emotion ONLY through (1) the SHAPE of each glowing orb, (2) the DIRECTION of the pupils,
(3) the SIZE of the pupils.
```

Проверка «прямой взгляд»: без прямого указания зрачки уезжают вправо, к панели. Работает:
`each pupil must sit EXACTLY in the centre of its orb, both looking straight out of the screen
directly at the viewer, symmetrical, parallel`.

Сиды прямого одобрительного взгляда: 9401, 9411, 9421, 9431 (`center-s*.png`).

## 11. РАБОЧИЙ РЕЦЕПТ ВЛАДЕЛЬЦА: короткий промпт + «только это, остальное без изменений» (12.12.2026)

Воркфлоу: `Qwen_image_2_1_i2i_Course_Edit`. Вес изображения должен быть выше веса промпта,
тогда модель правит референс, а не сочиняет заново.

Промпт — короткий, но с тремя обязательными уточнениями:

1. **что именно меняем** — «измени только панель…»;
2. **что не трогаем** — «остальное без изменений»;
3. **фон** — «фон должен быть прозрачным».

Пример, который дал лучший результат:

```
Измени только панель: вместо вопроса должен быть нарисован зелёный круг с белой галочкой
внутри (чекбокс). Остальное без изменений. Фон должен быть прозрачным.
```

Почему работает: длинные промпты с массой деталей («thick double-layered ring, hairline circuit
traces, crow's feet…») заставляют модель перерисовывать всё; короткое «только это» держит кадр.

Правило на будущее: сначала короткий промпт по этой схеме; длинные описания добавлять только
если короткого не хватает.

## 12. ЧТО ЗАДАЁТ «ВЕС»: выбор воркфлоу, а не ползунок (12.12.2026)

Правило владельца:

- **`Qwen_image_2_1_i2i_Course_Edit`** (image→image) — источник истины = **картинка**. Модель
  правит референс; промпт лишь говорит, что изменить. Так кадр сохраняется.
- **`Qwen_image_2_1_t2i_Course`** (text→image) — источник истины = **промпт**. Картинки нет,
  всё строится по тексту.

Промпт используется в обоих случаях, но «вес изображения» задаётся **самим воркфлоу**, а не
настройкой внутри него. Отсюда рабочее правило:

- надо сохранить персонажа один-в-один → **i2i** + короткий промпт («измени только X, остальное
  без изменений, фон прозрачный»);
- надо получить нового персонажа → **t2i** + длинный описательный промпт.

## 13. ПРАВИЛО: несколько референсов — только с распределением ролей (12.12.2026)

Если в графе больше одного изображения, промпт ОБЯЗАН сказать, что берётся откуда:

```
From <image1> take: eyes, expression, gaze direction.
From <image2> take: the colour of the eyes only.
From <image3> take: the panel shape and the symbol.
```

Без такого распределения модель усредняет референсы и копирует целиком тот, что «весомее» —
проверено на ошибке: дал `control-512` вторым референсом с формулировкой «make eyes white like in
<image2>», и модель перерисовала всю сцену по второму изображению (сфера, кольцо, панель, кольцо
стало тоньше, появилось свечение).

Правила, которые из этого следуют:

1. Один референс — промпт описывает только изменение.
2. Два и больше — явные роли по номерам (`<image1>`, `<image2>`) в первых строках промпта.
3. Если нужен только цвет/один признак — говорить именно «only the colour of X from <imageN>».
4. Если референс не нужен — не добавлять его: лишняя картинка всегда перетягивает стиль.
