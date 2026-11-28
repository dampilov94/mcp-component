# Keep directory listing within the read policy

Branch `task/88-list-files-boundaries` stacked on task 87.

- Distinguish a failed directory scan from an empty directory. Apply the same read
  path rules as file reads to children before returning metadata. Never return
  linked-target metadata. Safe links may be listed as name and type only.
- Preserve root ID, labels, sort order and the visible-item pagination counts.
- Add a focused offline check with a harmless symbolic link and excluded entries.

## Report

The listing applies `FileRoot` read checks before including a child. An admitted
link reports only its name and type. Other metadata comes from `lstat()`. A failed
directory scan returns `validation_failed`. Fixtures cover hidden paths, visible
link shape and order and visible counts.
