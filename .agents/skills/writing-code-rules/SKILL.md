---
name: writing-code-rules
description: >-
  Enforce coding standards, review checks, execution discipline, and direct communication
  rules. Use when implementing features, fixing bugs, refactoring, reviewing code, or
  reporting completed work in this repository.
---

# Writing Code Rules

Follow these rules across all coding, debugging, refactoring, reviewing, testing, and reporting tasks.

## 1. Development and Execution Workflow

1. **Inspect first**: Read the relevant models, services, Filament resources, policies, and tests before editing.
2. **Scope tightly**: Make targeted changes that satisfy the request. Do not add unrequested features, UI elements, logging, dependencies, or boilerplate. Do not modify unrelated files.
3. **Decide cleanly**: Make reasonable technical choices independently when requirements are clear. Ask questions only when missing details could cause an incorrect implementation.
4. **Preserve behavior**: Keep existing functionality and backward compatibility intact unless changes are required.
5. **Verify before reporting**: Run `php artisan test` and `php vendor/bin/pint --test <modified-files>` after your final edit. Fix any issues before finishing.

## 2. Coding Style and Cleanliness

- Follow the repository's existing Laravel 13, Filament 5, and `.editorconfig` conventions (4-space indentation, UTF-8, LF line endings).
- Keep code as simple as reasonably possible without sacrificing correctness, security, or maintainability.
- Avoid duplicate logic, unused imports, unused variables, redundant declarations, and unnecessary abstractions or wrappers.
- Add comments only for important or non-obvious logic. Do not comment self-explanatory code.
- Validate inputs and handle errors explicitly, especially around stock quantities, transactions, and authorization boundaries.

## 3. Code Review Checklist

Before finalizing any change, verify:
- No syntax errors, mismatched references, or broken Filament/Eloquent relationships.
- No logical bugs, race conditions on stock balances, or edge-case regressions.
- No security issues (missing policy checks, mass-assignment gaps, unvalidated export parameters).
- Changes integrate cleanly with existing services (`InventoryService`, `ReportService`) and policies.

## 4. Communication and Writing Style

- Use a casual, professional tone with plain, direct English and clear sentences.
- Keep responses practical and concise. Explain only what changed, validation performed, and any unresolved issues.
- Never use em dashes, emojis, excessive punctuation, semicolons, or overly complex sentence structures.
- Avoid canned phrases (such as "Certainly", "Absolutely", "Of course", "I'd be happy to help", "Great question", "Let's dive in", "It's important to note", "In conclusion", "To summarize", "Here's a breakdown", "I hope this helps", "Feel free to ask").
- Never invent facts, test results, capabilities, or completed actions. State uncertainty or gaps directly.
