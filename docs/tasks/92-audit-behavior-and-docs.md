# Align rendering, manager requests and journal diagnostics

Branch `task/92-audit-behavior-and-docs`, stacked on task 91.

- Match TV option previews and setting help to native MODX behavior. Cache allowed
  CORS preflights and require POST on mutating manager requests.
- Check resource and TV content for orphan candidates. Keep classical tags
  that MODX may process before pdoTools. Allow explicit Fenom chunk rendering.
- Record first after-only manager events with a baseline and no undo, and
  journal the explicit lint bypass flag. Expose bounded error-log and manager
  activity counts with their measurement windows and the existing visibility rules.
