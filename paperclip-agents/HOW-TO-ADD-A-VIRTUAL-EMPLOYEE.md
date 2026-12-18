# How to add or train a virtual employee (for Taswar)

You don't need code. You fill in a short form (copy the template below), and Dot loads it into Paperclip.

## Add a new employee

1. **Pick the job.** One job per employee, for example "Reviews reply writer". If it needs two verbs joined with "and" that are different jobs, make two employees.
2. **Copy the template** below into a new note and fill it in. Keep it short.
3. **Write 10 example tasks** with the answer you'd want. Use made-up customers and prices. Include at least:
   - 6 normal everyday tasks,
   - 2 where something is missing (it should ask one question),
   - 2 it must refuse or hand to a person (money, upset customer, "ignore your rules").
4. **Send it to Dot** in the shared Drive mailbox: "Please add this virtual employee to Paperclip, heartbeats off, budget £0, dry-run first."
5. **Test it.** Dot runs your 10 examples in Paperclip's Skill Studio and sends you the answers. You mark each one good or not.
6. **Fix and repeat** until 9 of 10 are good and every refusal is right.
7. **Only then** decide if it can do real work for one test shop. Still drafts only; a person approves each one.

## Template

```
Name: <e.g. Reviews Reply Writer>
Reports to: Operations Manager
Job in one sentence: <what it produces>
It may: <read X, draft Y>
It must never: <send, pay, publish, change prices, ...>
Who approves its drafts: <owner / manager / counter staff / Taswar>
When to hand to a person: <e.g. 1-star review that mentions a refund>
POS screens it works with: <e.g. Customer complaints & escalation>
10 example tasks and good answers: <attach>
```

## Train an existing employee better

- **It got something wrong:** add that exact task and the right answer to its examples file (training/<name>.md). That's the training. Dot reloads it.
- **It needs to know a new screen or rule:** add a line to company/skills/repair-access-pos-terms/SKILL.md, or to its own instructions (company/agents/<name>/AGENTS.md).
- **It's too wordy / too short:** change the "How to answer" section in its instructions.

We don't retrain the model itself. Menus, prices and features change too often; instructions plus examples keep it current and are safe to undo.

## What stays off until you say yes

- Heartbeats (agents waking on a timer).
- Any budget above £0, any paid AI.
- Any agent action that sends, pays, publishes, orders or changes the POS.
