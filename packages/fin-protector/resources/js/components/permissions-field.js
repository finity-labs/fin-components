// The role editor's permission tree. This file holds code only: every key,
// label, class name and sentence arrives with the page. Alpine draws the
// headings and the group headers. The rows are cloned from templates in the
// page and filled here, because a directive on every box costs about ten
// times as much script time. The templates are the layout's: where a box
// goes is read from what they hold.
export default function finProtectorPermissionsField({
    state,
    tree,
    isDisabled,
    openUpTo,
    openTab,
}) {
    // Kept out of Alpine's data on purpose: nothing here is watched.
    const selected = new Set()
    const held = new Set(tree.held)

    // As Filament's own checkbox list compares: no accents, no case.
    const fold = (text) =>
        (text ?? '')
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .toLowerCase()

    const isOffered = (box) => box.length === 2

    // The texts a search looks through, folded once. A row's own text is its
    // label, description, class name and package: no heading names the
    // package. A box's is its label, its key and its own description.
    const texts = tree.sections.map((section) => ({
        text: fold(section.label),
        groups: section.groups.map((group) => ({
            text: fold(group.label),
            rows: group.rows.map((row) => ({
                text: fold(`${row.label}\n${row.description ?? ''}\n${row.class ?? ''}\n${row.package ?? ''}`),
                boxes: row.boxes.map((box, place) =>
                    fold(`${tree.labels[box[1]]}\n${isOffered(box) ? tree.keys[box[0]] : (box[0] ?? '')}\n${row.notes?.[place]?.description ?? ''}`),
                ),
            })),
        })),
    }))

    // What a search and the filters show: for each group with a match, its
    // rows as [place of the row, the places of its boxes or null for all of
    // them]. Null while nothing is searched for and nothing is filtered.
    let found = null

    // The words searched for, folded.
    let words = []

    const keysOf = (group, rows) => {
        const keys = new Set()

        ;(rows ?? group.rows.map((row, place) => [place, null])).forEach(([place, boxes]) =>
            group.rows[place].boxes.forEach((box, boxPlace) => {
                if (isOffered(box) && (boxes === null || boxes.includes(boxPlace))) {
                    keys.add(box[0])
                }
            }),
        )

        return keys
    }

    // A scope is what a count and a bulk link speak for: its keys, each
    // once, and the ones among them that are shown right now.
    const scope = (groups) => {
        const every = new Set()

        groups.forEach((group) => keysOf(group).forEach((key) => every.add(key)))

        return {
            keys: [...every],
            shown: () => {
                if (found === null) {
                    return [...every]
                }

                const shown = new Set()

                groups.forEach((group) => {
                    if (found.has(group.id)) {
                        keysOf(group, found.get(group.id)).forEach((key) => shown.add(key))
                    }
                })

                return [...shown]
            },
            has: () => found === null || groups.some((group) => found.has(group.id)),
        }
    }

    const scopes = {
        all: scope(tree.sections.flatMap((section) => section.groups)),
        sections: tree.sections.map((section) => scope(section.groups)),
        groups: Object.fromEntries(
            tree.sections.flatMap((section) => section.groups.map((group) => [group.id, scope([group])])),
        ),
    }

    const isTicked = (key) => selected.has(tree.keys[key])

    // The tab each group stands on, by the group's id.
    const sectionOf = new Map(tree.sections.flatMap((section, place) => section.groups.map((group) => [group.id, place])))

    return {
        state,

        sections: Object.freeze(tree.sections),

        scopes: Object.freeze(scopes),

        isDisabled,

        open: new Set(),

        openBefore: null,

        // Counted up when a tick changed and when the search changed, so a header's count and a group's rows follow.
        ticks: 0,

        searches: 0,

        // The place of the tab that is open.
        tab: openTab,

        // What the two filters have ticked: types and packages. Nothing ticked is everything.
        types: [],

        packages: [],

        init() {
            this.readState()

            this.$watch('state', () => {
                if (!this.matchesState()) {
                    this.readState()
                    this.syncBoxes()
                }
            })

            this.$watch('types', () => this.refilter())
            this.$watch('packages', () => this.refilter())

            if (tree.boxes <= openUpTo) {
                this.setAll(true)
            }
        },

        // The groups with a header: of one section, or of all of them.
        groups(sectionIndex = null) {
            return this.sections
                .filter((section, place) => sectionIndex === null || place === sectionIndex)
                .flatMap((section) => section.groups.filter((group) => group.label !== null))
        },

        isOpen(id) {
            return this.open.has(id)
        },

        toggle(id) {
            this.open.has(id) ? this.open.delete(id) : this.open.add(id)
        },

        allOpen(sectionIndex = null) {
            return this.groups(sectionIndex).every((group) => this.open.has(group.id))
        },

        setAll(isOpen, sectionIndex = null) {
            this.groups(sectionIndex).forEach((group) =>
                isOpen ? this.open.add(group.id) : this.open.delete(group.id),
            )
        },

        toggleAll(sectionIndex = null) {
            this.setAll(!this.allOpen(sectionIndex), sectionIndex)
        },

        // A tab's badge: how many of its keys are ticked, or while a search or a filter is on, how many it shows.
        badge(sectionIndex) {
            const scope = this.scopes.sections[sectionIndex]

            return this.searches >= 0 && this.ticks >= 0 && found !== null
                ? scope.shown().length
                : scope.keys.filter(isTicked).length
        },

        // How many a filter has ticked. Its button reads the number in a badge, and Filament's word for all while it is 0.
        ticked(values) {
            return values.length
        },

        isSearching() {
            return this.searches >= 0 && found !== null
        },

        isShown(scope) {
            return this.searches >= 0 && scope.has()
        },

        // While a search or a filter is on, whether the open tab shows nothing. The status line then says so, on a tab the search left empty and on one a click opened.
        isOpenTabEmpty() {
            return this.isSearching() && !(this.scopes.sections[this.tab]?.has() ?? false)
        },

        search(text) {
            words = fold(text).split(/\s+/).filter((word) => word !== '')
            this.refilter()
        },

        // Filters what travelled with the page. A row shows when the filters take its type and its package. A box of it shows when every word is found: in the panel's or the group's name, in its row's own text, or in the box itself.
        refilter() {
            const types = [...this.types]
            const packages = [...this.packages]
            const isFiltered = types.length > 0 || packages.length > 0

            if (words.length === 0 && !isFiltered) {
                if (found !== null) {
                    found = null
                    // Every group back the way it was before the first letter.
                    this.open = this.openBefore
                    this.openBefore = null
                    this.searches++
                }

                return
            }

            if (found === null) {
                this.openBefore = new Set(this.open)
            }

            found = new Map()

            texts.forEach((section, sectionPlace) =>
                section.groups.forEach((group, groupPlace) => {
                    const data = tree.sections[sectionPlace].groups[groupPlace]
                    const above = words.filter((word) => !section.text.includes(word) && !group.text.includes(word))
                    const rows = []

                    group.rows.forEach((row, rowPlace) => {
                        const own = data.rows[rowPlace]

                        // A page's or a resource's row holds the boxes of its widgets too. Where the filter takes widgets and not the row's own type, those boxes alone are found.
                        const from = types.length === 0 || types.includes(own.type) ? 0 : types.includes(own.widgets?.type) ? own.widgets.from : undefined

                        if (from === undefined || (packages.length && !packages.includes(own.package ?? ''))) {
                            return
                        }

                        const left = above.filter((word) => !row.text.includes(word))

                        if (left.length === 0 && from === 0) {
                            rows.push([rowPlace, null])

                            return
                        }

                        // What the names above a box do not hold has to be in the box itself, all of it, and only such boxes show.
                        const boxes = row.boxes.flatMap((box, boxPlace) => (boxPlace >= from && left.every((word) => box.includes(word)) ? [boxPlace] : []))

                        if (boxes.length) {
                            rows.push([rowPlace, boxes])
                        }
                    })

                    if (rows.length) {
                        found.set(data.id, rows)
                    }
                }),
            )

            this.open = new Set(found.keys())
            this.searches++

            // The tab that is open shows nothing: the first one that shows something opens.
            if (!this.scopes.sections[this.tab]?.has()) {
                const first = this.scopes.sections.findIndex((scope) => scope.has())

                if (first !== -1) {
                    this.tab = first
                }
            }
        },

        // The figures a count reads, the same in every language. A search or a filter does not change them: who searches knows not everything is shown.
        count(scope) {
            return this.counted('figures', scope)
        },

        // The sentence a screen reader reads in place of the figures.
        sentence(scope) {
            return this.counted('sentence', scope)
        },

        // A count's line from the page, with its numbers in it: how many of the scope's keys are ticked, and how many it has.
        counted(form, scope) {
            const ticked = this.ticks >= 0 ? scope.keys.filter(isTicked).length : 0

            return this.$refs.counts.content.querySelector(`[data-count=${form}]`).textContent
                .replace(':selected', ticked)
                .replace(':total', scope.keys.length)
        },

        // The widest figures a count can read: every number at the role's total. They stand invisible in each count's cell, so a count keeps one width while a tick changes it, and the same width on every tab.
        widest() {
            const total = String(scopes.all.keys.length)

            return this.$refs.counts.content.querySelector('[data-count=figures]').textContent
                .replace(':selected', total)
                .replace(':total', total)
        },

        // A link is offered where it has a box to act on. Where no box of its scope can be ticked, or a search shows none of them, it is not there.
        canAct(scope) {
            return this.searches >= 0 && scope.shown().length > 0
        },

        allTicked(scope) {
            const keys = this.searches >= 0 && this.ticks >= 0 ? scope.shown() : []

            return keys.length > 0 && keys.every(isTicked)
        },

        // One click, one write of the state. Only what is shown and can be ticked changes.
        bulk(scope) {
            this.setKeys(scope.shown())
        },

        setKeys(keys) {
            if (this.isDisabled || keys.length === 0) {
                return
            }

            const tick = !keys.every(isTicked)

            keys.forEach((key) => (tick ? selected.add(tree.keys[key]) : selected.delete(tree.keys[key])))

            this.syncBoxes()
            this.write()
        },

        write() {
            this.state = tree.keys.filter((offered) => selected.has(offered))
            this.ticks++
            this.syncRows()
        },

        // Called from x-effect on a group's container, so it runs again when the group opens or closes, and when the search changes.
        // Where a row and its boxes go is read from the templates the page holds, never from a name: a row with cells puts the box of each of Filament's abilities in the group's column for it,
        // a row with room for places gets the group's places and puts it in its place, a page or a widget of one box is drawn as that box in front of its name where the page has a template for it,
        // and any other box goes into its row's boxes.
        draw(container, group, isOpen) {
            const version = String(this.searches)
            const isDrawn = isOpen && (found === null || found.has(group.id))

            if (isDrawn && container.dataset.drawn === version) {
                return
            }

            // Alpine does not look under x-ignore, where the rows stand, so it does not stop their tooltips either. They are stopped here before their rows go, so none stays open when a group closes or a search draws it again.
            container.querySelectorAll('[data-fin-protector-tip]').forEach((host) => window.Alpine.destroyTree(host))

            if (!isDrawn) {
                container.replaceChildren()
                delete container.dataset.drawn

                return
            }

            container.dataset.drawn = version

            const templates = this.$refs
            const clone = (name) => templates[name].content.firstElementChild.cloneNode(true)
            const rows = clone('rows')
            // Where the page has them: the table of the rows with columns, its row of headings, and the strip of the rows drawn as one box.
            const table = rows.querySelector('[data-table] table')
            const heads = rows.querySelector('[data-heads]')
            const singles = rows.querySelector('[data-singles]')
            // Rows drawn as one box, in their order: in the strip, where the page has one, else after the group's other rows.
            const after = document.createDocumentFragment()
            const note = (name, text, id) => {
                const line = clone(name)

                line.id = id

                if (text !== null) {
                    line.textContent = text
                }

                return line
            }

            // A package's heading, before the first of its rows in a place: in a row of its own over every cell where the rows go into a table, else as it stands.
            const headingOf = (name, isInTable) => {
                const heading = clone('package-head')

                heading.querySelector('[data-package]').textContent = name

                if (!isInTable) {
                    return heading
                }

                const line = clone('package-row')

                line.firstElementChild.firstElementChild.colSpan = 2 + group.columns.length
                line.firstElementChild.firstElementChild.append(heading)

                return line
            }

            // The source of the last row drawn in each place a row goes: the package's name, or undefined for the app's own. And the source of the last row drawn at all.
            const last = new Map()
            let source

            // The group's places, where the page has a template for them: one per column of the group, in its order, each with an invisible box for each label the group's rows give
            // that ability, shown by a search or not, so a place is as wide in every row of the group, a line wraps at the same place in every row, and a place lines up down the group.
            const places = templates.place === undefined ? [] : group.columns.map((place) => {
                const slot = clone('place')

                slot.dataset.place = place
                slot.append(
                    ...[...new Set(group.rows.flatMap((row) => row.boxes.filter((box, boxIndex) => row.places?.[boxIndex] === place).map((box) => box[1])))].map((label) => {
                        const sizer = clone('sizer')

                        sizer.lastElementChild.textContent = tree.labels[label]

                        return sizer
                    }),
                )

                return slot
            })

            // A heading for each column of the group, before the last cell, in the word the tree heads that ability's column with.
            if (heads !== null) {
                heads.lastElementChild.before(
                    ...group.columns.map((place) => {
                        const head = clone('head')

                        head.textContent = tree.labels[tree.heads[place]]

                        return head
                    }),
                )
            }

            ;(found === null ? group.rows.map((row, place) => [place, null]) : found.get(group.id)).forEach(([rowIndex, shown]) => {
                const row = group.rows[rowIndex]
                const isCustom = row.type === 'custom'
                // Only a resource row has places: a page or a widget of one box is that box, where the page has a template for it.
                const isSingle = !isCustom && row.places === undefined && row.boxes.length === 1 && templates.single !== undefined
                const element = isCustom ? clone('custom') : isSingle ? clone('single') : clone('row')
                const cells = element.querySelector('[data-cells]')
                const boxes = element.querySelector('[data-boxes]') ?? element
                const id = `${container.id}-${rowIndex}`
                const notes = []
                // The class of a twin, the policy's detail and why a box cannot be ticked: in a row of their own under a row with cells, where the page has one, or in the row's own line under its boxes, where it has one; else among the notes.
                const below = element.querySelector('[data-under]')
                const under = (cells !== null && templates['detail-row'] !== undefined) || below !== null ? [] : notes

                if (row.description) {
                    notes.push(note('description', row.description, `${id}-description`))
                }

                if (row.twin) {
                    under.push(note('source', row.class, `${id}-class`))
                }

                if (row.mark) {
                    notes.push(note(`mark-${row.mark}`, null, `${id}-mark`))
                }

                // The row that opens the panel: the line that says the role cannot open it, hidden until syncRows() has looked at the tab's boxes.
                if (row.opens && isOffered(row.boxes[0])) {
                    const closed = note('closed', null, `${id}-closed`)

                    closed.dataset.finProtectorClosed = `${sectionOf.get(group.id)}:${row.boxes[0][0]}`
                    notes.push(closed)
                }

                // One icon for all a row shares, with a line each in it, written before its tooltip starts and reads them.
                if (row.shared?.length) {
                    const shared = note('shared', null, `${id}-shared`)

                    shared.querySelector('[data-lines]').append(
                        ...row.shared.map((text) => {
                            const line = clone('shared-line')

                            line.textContent = text

                            return line
                        }),
                    )

                    notes.push(shared)
                }

                if (row.detail !== undefined) {
                    ;(tree.details[row.detail] ?? []).forEach((line, place) => under.push(note('detail', line, `${id}-detail-${place}`)))
                }

                if (!isCustom) {
                    const label = element.querySelector('[data-label]')

                    label.id = id
                    label.firstElementChild.textContent = row.label
                    element.setAttribute('aria-labelledby', id)

                    if (templates[row.type]) {
                        label.append(clone(row.type))
                    }

                    if (notes.length) {
                        element.querySelector('[data-notes]').append(...notes)
                    }
                }

                // A resource row gets every place of its group, where its template has room for them, before its boxes go in.
                const placesOfRow = element.querySelector('[data-places]')

                if (placesOfRow !== null && row.places !== undefined) {
                    placesOfRow.append(...places.map((slot) => slot.cloneNode(true)))
                }

                // The cells of Filament's abilities, by their place among the twelve, where the row has cells.
                const placed = new Map()
                // The boxes of its widgets go below the row's own: under the cells of a resource, where the page has a row for them, else among its other boxes.
                const widgets = cells !== null && row.places !== undefined && templates['widget-row'] !== undefined ? clone('widget-row') : null
                const lines = widgets?.querySelector('[data-widgets]') ?? boxes

                row.boxes.forEach((box, boxIndex) => {
                    if (shown !== null && !shown.includes(boxIndex)) {
                        return
                    }

                    // A row drawn as one box holds its box: it is filled where it stands.
                    if (isSingle) {
                        this.fill(element, box, id, boxIndex)

                        return
                    }

                    // A box goes into a column the group has, or into its place where the row has one for it; any other into the row's boxes.
                    const place = cells !== null && group.columns.includes(row.places?.[boxIndex]) ? row.places[boxIndex] : -1
                    const slot = element.querySelector(`[data-place="${row.places?.[boxIndex] ?? -1}"]`)
                    const cell = place >= 0 ? clone('cell') : clone('box')
                    const target = this.fill(cell, box, id, boxIndex, under === notes ? null : under)

                    // The notes of a custom permission stand under its one box, and those of a widget's box under that box.
                    const { description, mark } = row.notes?.[boxIndex] ?? {}
                    const own = isCustom
                        ? notes
                        : [
                              ...(description ? [note('description', description, `${id}-${boxIndex}-description`)] : []),
                              ...(mark ? [note(`mark-${mark}`, null, `${id}-${boxIndex}-mark`)] : []),
                          ]

                    if (own.length) {
                        target.setAttribute('aria-describedby', [target.getAttribute('aria-describedby'), ...own.map((line) => line.id)].filter(Boolean).join(' '))
                        cell.append(...own)
                    }

                    if (place >= 0) {
                        placed.set(place, cell)
                    } else if (slot !== null) {
                        slot.append(cell)
                    } else if (boxIndex >= row.widgets?.from) {
                        // The box of a widget stands on a line of its own.
                        cell.dataset.widget = ''
                        lines.append(cell)
                    } else {
                        boxes.append(cell)
                    }
                })

                // A row ends at its last box of Filament's abilities: the places after it that hold none of its boxes are left out, so no line of the row stands empty, and its other boxes follow.
                // An empty place before it stays, so the boxes after it keep their places when the row lacks an ability or a search hides a box. A row with no place has its boxes beside its name.
                const slots = [...element.querySelectorAll('[data-place]')]

                while (slots.length && slots.at(-1).querySelector(':scope > :not([data-sizer])') === null) {
                    slots.pop().remove()
                }

                // A cell for each column of the group, before the last cell: the row's box of that ability, or an empty cell where it has none or a search hides it, so the columns stay as the group has them.
                if (cells !== null) {
                    cells.lastElementChild.before(...group.columns.map((place) => placed.get(place) ?? clone('gap')))
                }

                // Once the boxes are filled, so the reasons of the boxes nobody can tick are among the lines under the row: the row is described by its notes and those lines.
                if (!isCustom) {
                    const described = under === notes ? notes : [...notes, ...under]

                    if (described.length) {
                        element.setAttribute('aria-describedby', described.map((line) => line.id).join(' '))
                    }

                    // The lines under a row: in its own line under its boxes, or in a row that spans every cell of a row with cells: the name's, one per column and the last.
                    if (under !== notes && under.length) {
                        if (below !== null) {
                            below.append(...under)
                        } else {
                            const lines = clone('detail-row')

                            lines.firstElementChild.colSpan = 2 + group.columns.length
                            lines.firstElementChild.append(...under)
                            cells.after(lines)
                        }
                    }
                }

                // The name stands beside both rows, so the widgets begin right under the cells however many notes the name has.
                if (widgets !== null && lines.childElementCount > 0) {
                    widgets.firstElementChild.colSpan = 1 + group.columns.length
                    cells.firstElementChild.rowSpan = 2
                    cells.after(widgets)
                }

                // A line under the boxes that got nothing is left out.
                if (below !== null && below.childElementCount === 0) {
                    below.remove()
                }

                // A row with one box to tick needs no checkbox of its own, and keeps the empty place.
                const check = element.querySelector('[data-check]')

                if (check !== null && !this.isDisabled && element.querySelectorAll('input[data-key]').length > 1) {
                    const bulk = clone('bulk')
                    const name = bulk.querySelector('[data-select]')

                    // Named "Select all" and the row's label, so ten checkboxes do not all read alike.
                    name.id = `${id}-bulk`
                    bulk.querySelector('input').setAttribute('aria-labelledby', `${name.id} ${id}`)
                    check.append(bulk)
                }

                // A row drawn as one box goes into the strip, where the page has one, else after the group's other rows; a row with cells into the table; any other into the group's rows.
                const into = isCustom || isSingle ? (singles ?? after) : (table ?? rows)
                // Where the page has no strip, the rows that go after the others stand among the group's rows too.
                const place = into === after ? rows : into

                // The rows of one source stand together: those that go after the others go in before the next source's rows begin.
                if (row.package !== source) {
                    rows.append(after)
                    source = row.package
                }

                // A package is named once over its rows: beside the group's heading where the group names it, else in a heading before the first of them in each place.
                // Into the place, not where the row goes: a row that waits to go after the others has its heading among the group's rows at once, over the source's other rows too.
                if (group.package === undefined && row.package !== undefined && last.get(place) !== row.package) {
                    place.append(headingOf(row.package, place === table))
                }

                last.set(place, row.package)
                into.append(element)
            })

            rows.append(after)

            // A table no row went into, and a strip nothing went into, are left out.
            if (table !== null && table.tBodies.length === 0) {
                rows.querySelector('[data-table]').remove()
            }

            if (singles !== null && singles.childElementCount === 0) {
                singles.remove()
            }

            // The rows are not in the page yet, so x-ignore is not above them: each tooltip in them starts here, with every line and badge already in place.
            rows.querySelectorAll('[data-fin-protector-tip]').forEach((host) => window.Alpine.initTree(host))

            container.replaceChildren(rows)
            this.syncRows(container)
        },

        // Fills one box, wherever the page has it stand: the checkbox or the view page's icon, its label, its key, whether it is ticked, and for a box nobody can tick its reason.
        // The reason goes into the row's lines under it, where the row has them (lines), as the box's own label and then the reason, so the box's cell or place keeps only the box;
        // else it is a line in the box's own place. The box is described by the reason itself. Returns what the box's notes describe.
        fill(element, box, rowId, boxIndex, lines = null) {
            const input = element.querySelector('input')
            const text = element.querySelector('[data-text]')
            // The view page draws an icon in place of the checkbox: the notes describe the icon with its label.
            const described = input ?? text.parentElement
            const isHeld = isOffered(box) ? isTicked(box[0]) : held.has(box[0])

            text.textContent = tree.labels[box[1]]

            if (input === null) {
                element.querySelector('[data-held]').hidden = !isHeld
                element.querySelector('[data-not-held]').hidden = isHeld
            } else {
                input.disabled = this.isDisabled || !isOffered(box)
                input.checked = isHeld

                if (isOffered(box)) {
                    input.dataset.key = box[0]
                }
            }

            if (!isOffered(box)) {
                const line = lines === null ? null : this.$refs['reason-line'].content.firstElementChild.cloneNode(true)
                const reason = line === null ? this.$refs.reason.content.firstElementChild.cloneNode(true) : line.querySelector('[data-fin-protector-reason]')

                reason.id = `${rowId}-${boxIndex}-reason`
                reason.textContent = this.reason(box)
                described.setAttribute('aria-describedby', reason.id)

                if (line === null) {
                    element.append(reason)
                } else {
                    line.id = `${rowId}-${boxIndex}-reason-line`
                    line.querySelector('[data-fin-protector-reason-label]').textContent = tree.labels[box[1]]
                    lines.push(line)
                }
            }

            return described
        },

        // One listener on the root for every box, and for every row's checkbox.
        tick(event) {
            const input = event.target

            if (this.isDisabled) {
                return
            }

            // A row's checkbox ticks the row's shown boxes, or clears them all once all are ticked.
            const check = input.closest?.('[data-fin-protector-bulk=row]')

            if (check) {
                this.setKeys(
                    [...check.closest('[data-fin-protector-row]').querySelectorAll('input[data-key]')].map((box) => Number(box.dataset.key)),
                )

                return
            }

            if (input.dataset.key === undefined) {
                return
            }

            const key = tree.keys[input.dataset.key]

            input.checked ? selected.add(key) : selected.delete(key)

            // The same key can be drawn twice: a class on two panels, or two classes with one key.
            this.$root
                .querySelectorAll(`input[data-key="${input.dataset.key}"]`)
                .forEach((twin) => (twin.checked = input.checked))

            this.write()
        },

        // Each row's checkbox is ticked when every box it acts on is, and only then.
        syncRows(within = this.$root) {
            within.querySelectorAll('[data-fin-protector-bulk=row]').forEach((check) => {
                const inputs = [...check.closest('[data-fin-protector-row]').querySelectorAll('input[data-key]')]

                check.querySelector('input').checked = inputs.every((input) => input.checked)
            })

            this.syncClosed()
        },

        // The line under a row that opens a panel shows while that box is unticked and another box of its tab is ticked.
        syncClosed() {
            this.$root.querySelectorAll('[data-fin-protector-closed]').forEach((line) => {
                const [section, key] = line.dataset.finProtectorClosed.split(':').map(Number)

                line.hidden = isTicked(key) || !scopes.sections[section].keys.some((other) => other !== key && isTicked(other))
            })
        },

        syncBoxes() {
            this.$root
                .querySelectorAll('input[data-key]')
                .forEach((input) => (input.checked = isTicked(input.dataset.key)))
        },

        reason(box) {
            const text =
                this.$refs.reasons.content.querySelector(
                    `[data-reason="${box[2]}"]`,
                )?.textContent ?? ''

            return text.replace(':detail', box[3] ?? '')
        },

        readState() {
            selected.clear()
            ;(this.state ?? []).forEach((key) => selected.add(key))
            this.ticks++
            this.syncRows()
        },

        matchesState() {
            const list = this.state ?? []

            return (
                list.length === selected.size &&
                list.every((key) => selected.has(key))
            )
        },
    }
}
