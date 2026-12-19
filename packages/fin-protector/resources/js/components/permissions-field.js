// The role editor's permission tree. This file holds code only: every key,
// label, class name and sentence arrives with the page. Alpine draws the
// headings and the group headers. The rows are cloned from templates in the
// page and filled here, because a directive on every box costs about ten
// times as much script time.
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
    // label, description and class name. A box's is its label and its key.
    const texts = tree.sections.map((section) => ({
        text: fold(section.label),
        groups: section.groups.map((group) => ({
            text: fold(group.label),
            rows: group.rows.map((row) => ({
                text: fold(`${row.label}\n${row.description ?? ''}\n${row.class ?? ''}`),
                boxes: row.boxes.map((box) =>
                    fold(`${tree.labels[box[1]]}\n${isOffered(box) ? tree.keys[box[0]] : (box[0] ?? '')}`),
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

        // What a closed filter reads: the names of what it has ticked, in the order it lists them. Null when nothing is ticked.
        chosen(options, values) {
            const names = options.filter(([value]) => values.includes(value)).map(([, name]) => name)

            return names.length ? names.join(', ') : null
        },

        isSearching() {
            return this.searches >= 0 && found !== null
        },

        isShown(scope) {
            return this.searches >= 0 && scope.has()
        },

        anyShown() {
            return this.searches >= 0 && (found === null || found.size > 0)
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

                        if ((types.length && !types.includes(own.type)) || (packages.length && !packages.includes(own.package ?? ''))) {
                            return
                        }

                        const left = above.filter((word) => !row.text.includes(word))

                        if (left.length === 0) {
                            rows.push([rowPlace, null])

                            return
                        }

                        // What the names above a box do not hold has to be in the box itself, all of it, and only such boxes show.
                        const boxes = row.boxes.flatMap((box, boxPlace) => (left.every((word) => box.includes(word)) ? [boxPlace] : []))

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

        count(scope) {
            const shown = this.searches >= 0 && found !== null ? scope.shown().length : null
            const ticked = this.ticks >= 0 ? scope.keys.filter(isTicked).length : 0
            const line = this.$refs.counts.content.querySelector(
                shown === null ? '[data-count=plain]' : '[data-count=shown]',
            ).textContent

            return line.replace(':selected', ticked).replace(':total', scope.keys.length).replace(':shown', shown ?? '')
        },

        // The widest a count can read, plain or with what is shown: every number at the role's total. It stands invisible in each count's cell, so a count keeps one width while a tick, a search or a filter changes it, and the same width on every tab.
        widest(form) {
            const total = String(scopes.all.keys.length)
            const line = this.$refs.counts.content.querySelector(`[data-count=${form}]`).textContent

            return line.replace(':selected', total).replace(':total', total).replace(':shown', total)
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
        draw(container, group, isOpen) {
            const version = String(this.searches)

            if (!isOpen || (found !== null && !found.has(group.id))) {
                container.replaceChildren()
                delete container.dataset.drawn

                return
            }

            if (container.dataset.drawn === version) {
                return
            }

            container.dataset.drawn = version

            const templates = this.$refs
            const rows = templates.rows.content.firstElementChild.cloneNode(false)
            const clone = (name) => templates[name].content.firstElementChild.cloneNode(true)
            const note = (name, text, id) => {
                const line = clone(name)

                line.id = id

                if (text !== null) {
                    line.textContent = text
                }

                return line
            }

            ;(found === null ? group.rows.map((row, place) => [place, null]) : found.get(group.id)).forEach(([rowIndex, shown]) => {
                const row = group.rows[rowIndex]
                const isCustom = row.type === 'custom'
                const element = clone(isCustom ? 'custom' : 'row')
                const boxes = element.querySelector('[data-boxes]') ?? element
                const id = `${container.id}-${rowIndex}`
                const notes = []

                if (row.description) {
                    notes.push(note('description', row.description, `${id}-description`))
                }

                if (row.twin) {
                    notes.push(note('source', row.class, `${id}-class`))
                }

                if (row.mark) {
                    notes.push(note(`mark-${row.mark}`, null, `${id}-mark`))
                }

                ;(row.shared ?? []).forEach((line, place) => notes.push(note('shared', line, `${id}-shared-${place}`)))

                if (row.detail !== undefined) {
                    ;(tree.details[row.detail] ?? []).forEach((line, place) => notes.push(note('detail', line, `${id}-detail-${place}`)))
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
                        element.setAttribute('aria-describedby', notes.map((line) => line.id).join(' '))
                        element.querySelector('[data-notes]').append(...notes)
                    }
                }

                row.boxes.forEach((box, boxIndex) => {
                    if (shown !== null && !shown.includes(boxIndex)) {
                        return
                    }

                    const cell = clone('box')
                    const input = cell.querySelector('input')
                    // The view page draws an icon in place of the checkbox, and the box's notes describe the box itself.
                    const described = input ?? cell.firstElementChild
                    const isHeld = isOffered(box) ? isTicked(box[0]) : held.has(box[0])

                    cell.querySelector('[data-text]').textContent = tree.labels[box[1]]

                    if (input === null) {
                        cell.querySelector('[data-held]').hidden = !isHeld
                        cell.querySelector('[data-not-held]').hidden = isHeld
                    } else {
                        input.disabled = this.isDisabled || !isOffered(box)
                        input.checked = isHeld

                        if (isOffered(box)) {
                            input.dataset.key = box[0]
                        }
                    }

                    if (!isOffered(box)) {
                        const reason = clone('reason')

                        reason.id = `${id}-${boxIndex}-reason`
                        reason.textContent = this.reason(box)
                        described.setAttribute('aria-describedby', reason.id)
                        cell.append(reason)
                    }

                    if (isCustom && notes.length) {
                        described.setAttribute('aria-describedby', [described.getAttribute('aria-describedby'), ...notes.map((line) => line.id)].filter(Boolean).join(' '))
                        cell.append(...notes)
                    }

                    boxes.append(cell)
                })

                // A row with one box to tick needs no checkbox of its own, and keeps the empty place.
                if (!isCustom && !this.isDisabled && boxes.querySelectorAll('input[data-key]').length > 1) {
                    const check = clone('bulk')
                    const name = check.querySelector('[data-select]')

                    // Named "Select all" and the row's label, so ten checkboxes do not all read alike.
                    name.id = `${id}-bulk`
                    check.querySelector('input').setAttribute('aria-labelledby', `${name.id} ${id}`)
                    element.querySelector('[data-check]').append(check)
                }

                rows.append(element)
            })

            container.replaceChildren(rows)
            this.syncRows(container)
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
