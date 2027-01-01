---
name: review
description: "Reviews a change of this API before it is given to the person: what was asked, access, limits, tests, addresses, names. Use it after every change, or when asked to check, verify or audit the work."
---

# Review a change

`orbel check` already refuses wrong folders, forbidden imports and silenced tools. Look for what it cannot see, in this order:

1. **The request.** Take it sentence by sentence. For each one, name the line of code that does it, and the test that proves it. A sentence without both is a fault.
2. **The access.** Run `orbel routes`. For each address that changed: is it what the person said? Does a test get 403 or 404 there?
3. **The proof.** For each refusal, `->guard(…)`, limit, `$caller->id` in a repository and unique key that changed: take it away, run `orbel test`, and put it back. A test must fail. When none does, write it.
4. **The SQL.** Is each text fixed, with each value as a parameter?
5. **The states.** For a new state, read each gesture: does it say yes or no to it on purpose?
6. **What nobody asked.** A refusal, a field or an address that the person did not ask for: take it away, or tell them.
7. **What is shown.** Does a view show something that this user must not see?
8. **The names.** Take each new name alone, without its code: file, class, function, field, address. Write what somebody who arrives today would understand, then read the code. When the two differ, or when the person would use another word, change the name. Programs already read a field, an address or the code of a refusal that is online: ask before.
9. **What is too much.** Is there code that nothing calls, or the same thing twice?

Give a list, the most serious first: file, line, what is wrong, how to fix it. Say "nothing to fix" when it is so. After step 3, `git diff` or a last `orbel check` proves that everything is back.
