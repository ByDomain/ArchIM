<p align="center">
  <img src="../archim-logo-dark.svg" alt="ArchIM — Archetype-based Information Management" width="480">
</p>

# Architecture diagrams

C4 diagrams of ArchIM in PlantUML. The context map of modules is kept as a Mermaid diagram in the
[target model](../knowledge-base/target-model/README.md#context-map); container and deployment diagrams are added here
per module once its deployment unit exists ([roadmap](../knowledge-base/target-model/roadmap.md)).

- `skins/c4/` — C4-PlantUML skins (`C4_Context`, `C4_Container`, `C4_Component`, `C4_Deployment`); include the one you
  need with `!include ./skins/c4/C4_Container.puml`.
- `skins/database.puml` — skin for database diagrams of read models.
