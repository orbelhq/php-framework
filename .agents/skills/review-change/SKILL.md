---
name: review-change
description: Reviews a change of this core for what the tools cannot see, such as an invented behavior, a test that proves nothing, or a limit that was gone around. Use before each commit and each pull request.
---

# Review a change

The checks already refuse sizes, types, forbidden words and silenced tools. Read `git diff` against the branch `4.x`,
and look for the rest in this order:

1. **Invented.** For each new class, public method, setting, code of refusal and header: which sentence of which rule
   asks for it? Without a sentence, take it away.
2. **From memory.** For each outside function, option and package: where did you read it? Open it again when you do not
   know.
3. **A test that proves nothing.** For each new test, change the line of `src/` that it protects, run it, and put the
   line back. It must fail. A pattern that finds nothing, an empty list and a caught exception all pass in silence.
4. **Gone around.** Did a limit make the code harder to read: a step that has no meaning of its own, a class that only
   holds the rest, a list that carries named things? Improve the design.
5. **Cost.** Count the queries and the loops for 1,000 times more rows.
6. **Names and comments.** Say what each class does in one sentence, without "and". Take each comment away: does a
   reader now get something wrong? Without a yes, it stays away.
7. **What was said.** Does each "it works" have a command and its answer? Otherwise write "not checked".

Give a list, the most serious first: file, line, what is wrong, how to correct it. Say "nothing to correct" when it is
so: do not invent a fault. After step 3, `git diff` proves that each line is back.
