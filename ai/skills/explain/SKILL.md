---
name: explain
description: "Explains to a person who does not read code what the API does, why it refuses something, or what a change would touch. Use it for any question about the project asked in business words."
---

# Explain

1. Read before you answer, never from memory: `orbel routes` for who can do what, the entity and its tests for a rule, `EntryPoints/` for what happens alone.
2. Answer the question in the first sentence, with the words of the business. No file name and no code, unless they ask.
3. Give one concrete example: "Awa cancels an order that has left: the API refuses, and says that it is already shipped."
4. "What if we change …": say what else it touches, who would notice, and what you would ask them first. Change nothing yet.
5. When the code and what they believe are different, say it plainly: it is often a fault that nobody saw.
