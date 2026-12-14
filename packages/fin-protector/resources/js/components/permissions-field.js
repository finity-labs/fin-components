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
}) {
    // Kept out of Alpine's data on purpose: nothing here is watched.
    const selected = new Set()
    const held = new Set(tree.held)

    return {
        state,

        sections: Object.freeze(tree.sections),

        isDisabled,

        open: new Set(),

        init() {
            this.readState()

            this.$watch('state', () => {
                if (!this.matchesState()) {
                    this.readState()
                    this.syncBoxes()
                }
            })

            if (tree.boxes <= openUpTo) {
                this.setAll(true)
            }
        },

        groups() {
            return this.sections.flatMap((section) =>
                section.groups.filter((group) => group.label !== null),
            )
        },

        isOpen(id) {
            return this.open.has(id)
        },

        toggle(id) {
            this.open.has(id) ? this.open.delete(id) : this.open.add(id)
        },

        allOpen() {
            return this.groups().every((group) => this.open.has(group.id))
        },

        setAll(isOpen) {
            this.groups().forEach((group) =>
                isOpen ? this.open.add(group.id) : this.open.delete(group.id),
            )
        },

        toggleAll() {
            this.setAll(!this.allOpen())
        },

        // Called from x-effect on a group's container, so it runs again when the group opens or closes.
        draw(container, group, isOpen) {
            if (!isOpen) {
                container.replaceChildren()

                return
            }

            if (container.childElementCount) {
                return
            }

            const templates = this.$refs
            const rows = templates.rows.content.firstElementChild.cloneNode(false)

            group.rows.forEach((row, rowIndex) => {
                const isCustom = row.type === 'custom'
                const element = (isCustom ? templates.custom : templates.row)
                    .content.firstElementChild.cloneNode(true)
                const boxes = element.querySelector('[data-boxes]') ?? element

                if (!isCustom) {
                    const label = element.querySelector('[data-label]')
                    const id = `${container.id}-${rowIndex}`

                    label.id = id
                    label.firstElementChild.textContent = row.label
                    element.setAttribute('aria-labelledby', id)

                    if (templates[row.type]) {
                        label.append(templates[row.type].content.firstElementChild.cloneNode(true))
                    }
                }

                row.boxes.forEach((box, boxIndex) => {
                    const cell = templates.box.content.firstElementChild.cloneNode(true)
                    const input = cell.querySelector('input')
                    const isOffered = box.length === 2

                    cell.querySelector('[data-text]').textContent = tree.labels[box[1]]
                    input.disabled = this.isDisabled || !isOffered

                    if (isOffered) {
                        input.dataset.key = box[0]
                        input.checked = selected.has(tree.keys[box[0]])
                    } else {
                        const reason = templates.reason.content.firstElementChild.cloneNode(true)

                        reason.id = `${container.id}-${rowIndex}-${boxIndex}-reason`
                        reason.textContent = this.reason(box)
                        input.checked = held.has(box[0])
                        input.setAttribute('aria-describedby', reason.id)
                        cell.append(reason)
                    }

                    boxes.append(cell)
                })

                rows.append(element)
            })

            container.append(rows)
        },

        // One listener on the root for every box.
        tick(event) {
            const input = event.target

            if (input.dataset.key === undefined || this.isDisabled) {
                return
            }

            const key = tree.keys[input.dataset.key]

            input.checked ? selected.add(key) : selected.delete(key)

            // The same key can be drawn twice: a class on two panels, or two classes with one key.
            this.$root
                .querySelectorAll(`input[data-key="${input.dataset.key}"]`)
                .forEach((twin) => (twin.checked = input.checked))

            this.state = tree.keys.filter((offered) => selected.has(offered))
        },

        syncBoxes() {
            this.$root
                .querySelectorAll('input[data-key]')
                .forEach((input) => (input.checked = selected.has(tree.keys[input.dataset.key])))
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
